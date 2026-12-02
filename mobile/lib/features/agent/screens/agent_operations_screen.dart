import 'package:flutter/material.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/premium_widgets.dart';
import '../../shared/screens/report_incident_screen.dart';

class AgentOperationsScreen extends StatefulWidget {
  final ApiClient apiClient;

  const AgentOperationsScreen({super.key, required this.apiClient});

  @override
  State<AgentOperationsScreen> createState() => _AgentOperationsScreenState();
}

class _AgentOperationsScreenState extends State<AgentOperationsScreen> {
  List<Map<String, dynamic>> _devices = [];
  List<Map<String, dynamic>> _sessions = [];
  List<Map<String, dynamic>> _plans = [];
  Map<String, dynamic>? _currentSub;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final results = await Future.wait([
        widget.apiClient.get('/agent/devices'),
        widget.apiClient.get('/agent/sessions'),
        widget.apiClient.get('/subscriptions/current'),
        widget.apiClient.get('/subscriptions/plans'),
      ]);
      setState(() {
        _devices = (results[0]['data'] as List<dynamic>? ?? []).cast<Map<String, dynamic>>();
        _sessions = (results[1]['data'] as List<dynamic>? ?? []).cast<Map<String, dynamic>>();
        _currentSub = results[2]['subscription'] as Map<String, dynamic>?;
        _plans = (results[3]['data'] as List<dynamic>? ?? []).cast<Map<String, dynamic>>();
      });
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _subscribe(String planUuid) async {
    if (_devices.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('No Agent Box assigned to subscribe.')),
      );
      return;
    }
    try {
      await widget.apiClient.post('/subscriptions/subscribe', {
        'plan_uuid': planUuid,
        'agent_box_uuid': _devices.first['uuid'],
      });
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Subscription activated.')),
        );
      }
      await _load();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
      }
    }
  }

  Future<void> _confirmCashPayment(String sessionUuid, String reference) async {
    try {
      final res = await widget.apiClient.post('/payments/sessions/$sessionUuid/cash', {
        'idempotency_key': 'agent-cash-$sessionUuid-${DateTime.now().millisecondsSinceEpoch}',
        'notes': 'Agent-assisted cash payment confirmed via SmartCharge mobile',
      });
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Cash receipt ${res['receipt_number'] ?? reference} confirmed. Charging authorized.')),
        );
      }
      await _load();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
      }
    }
  }

  Future<void> _cancelSub(String subUuid) async {
    try {
      await widget.apiClient.post('/subscriptions/cancel', {
        'subscription_uuid': subUuid,
      });
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Subscription cancelled.')),
        );
      }
      await _load();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(_error!, textAlign: TextAlign.center),
              const SizedBox(height: 12),
              ElevatedButton(onPressed: _load, child: const Text('Retry')),
            ],
          ),
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 6, 16, 20),
        children: [
          const Text(
            'Assigned Agent Boxes',
            style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: AppTheme.textPrimary),
          ),
          const SizedBox(height: 10),
          if (_devices.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Text('No Agent Boxes assigned yet.', style: TextStyle(color: AppTheme.textMuted)),
              ),
            )
          else
            ..._devices.map((d) {
              final online = d['online_status'] == 'online';
              return Card(
                margin: const EdgeInsets.only(bottom: 10),
                child: ListTile(
                  contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                  leading: Container(
                    width: 44,
                    height: 44,
                    decoration: BoxDecoration(
                      color: online ? AppTheme.mintSoft : AppTheme.inputFill,
                      borderRadius: BorderRadius.circular(14),
                    ),
                    child: Icon(
                      Icons.ev_station_rounded,
                      color: online ? AppTheme.smartGreenDark : AppTheme.textMuted,
                    ),
                  ),
                  title: Text(
                    '${d['serial_number']} (${d['hardware_model']})',
                    style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                  ),
                  subtitle: Text(
                    'Charging: ${d['charging_status']}',
                    style: const TextStyle(fontSize: 12, color: AppTheme.textMuted),
                  ),
                  trailing: StatusPill(status: '${d['online_status'] ?? 'offline'}'),
                ),
              );
            }),

          const SizedBox(height: 18),
          const Text(
            'Station Subscription',
            style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: AppTheme.textPrimary),
          ),
          const SizedBox(height: 10),
          if (_currentSub != null)
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: AppTheme.mintSoft,
                borderRadius: BorderRadius.circular(20),
                border: Border.all(color: AppTheme.mintBorder),
              ),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          '${(_currentSub!['plan'] as Map?)?['name'] ?? 'Active Plan'}',
                          style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15, color: AppTheme.forestDark),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          'Renews: ${_currentSub!['renews_at'] ?? '—'}',
                          style: const TextStyle(fontSize: 12, color: AppTheme.textMuted),
                        ),
                      ],
                    ),
                  ),
                  TextButton(
                    onPressed: () => _cancelSub(_currentSub!['uuid'] as String),
                    child: const Text('Cancel', style: TextStyle(color: Color(0xFFB91C1C), fontWeight: FontWeight.w700)),
                  ),
                ],
              ),
            )
          else if (_plans.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Text('No subscription plans available.', style: TextStyle(color: AppTheme.textMuted)),
              ),
            )
          else
            ..._plans.map((p) => Card(
                  margin: const EdgeInsets.only(bottom: 10),
                  child: ListTile(
                    contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                    title: Text('${p['name']}', style: const TextStyle(fontWeight: FontWeight.w700)),
                    subtitle: Text('TZS ${p['monthly_fee_tzs']} / month', style: const TextStyle(color: AppTheme.smartGreenDark, fontWeight: FontWeight.w600)),
                    trailing: ElevatedButton(
                      onPressed: () => _subscribe(p['uuid'] as String),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppTheme.smartGreen,
                        foregroundColor: AppTheme.navy950,
                        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                      ),
                      child: const Text('Subscribe'),
                    ),
                  ),
                )),

          const SizedBox(height: 14),
          OutlinedButton.icon(
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute(
                builder: (_) => ReportIncidentScreen(apiClient: widget.apiClient),
              ),
            ),
            icon: const Icon(Icons.report_problem_outlined),
            label: const Text('Report Equipment / Safety Incident'),
          ),
          const SizedBox(height: 18),
          const Text(
            'Recent Charging Activity',
            style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: AppTheme.textPrimary),
          ),
          const SizedBox(height: 10),
          if (_sessions.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Text('No charging sessions yet.', style: TextStyle(color: AppTheme.textMuted)),
              ),
            )
          else
            ..._sessions.map((s) => Card(
                  margin: const EdgeInsets.only(bottom: 10),
                  child: ListTile(
                    contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
                    title: Text(
                      '${s['reference']} · TZS ${s['quoted_amount_tzs']}',
                      style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                    ),
                    subtitle: Text(
                      '${s['customer_name'] ?? 'Customer'} · ${s['device_serial'] ?? ''}',
                      style: const TextStyle(fontSize: 12, color: AppTheme.textMuted),
                    ),
                    trailing: s['status'] == 'pending_payment'
                        ? ElevatedButton(
                            onPressed: () => _confirmCashPayment('${s['uuid']}', '${s['reference']}'),
                            style: ElevatedButton.styleFrom(
                              backgroundColor: AppTheme.smartGreen,
                              foregroundColor: AppTheme.navy950,
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                            ),
                            child: const Text('Confirm Cash', style: TextStyle(fontSize: 11)),
                          )
                        : StatusPill(status: '${s['status'] ?? 'pending'}'),
                  ),
                )),
        ],
      ),
    );
  }
}
