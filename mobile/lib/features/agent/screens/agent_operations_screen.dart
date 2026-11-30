import 'package:flutter/material.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';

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
        padding: const EdgeInsets.all(16),
        children: [
          const Text('Assigned Agent Boxes', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
          const SizedBox(height: 8),
          if (_devices.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Text('No Agent Boxes assigned yet.', style: TextStyle(color: Colors.black54)),
              ),
            )
          else
            ..._devices.map((d) {
              final online = d['online_status'] == 'online';
              return Card(
                child: ListTile(
                  leading: Icon(
                    Icons.ev_station,
                    color: online ? AppTheme.smartGreenDark : Colors.grey,
                  ),
                  title: Text('${d['serial_number']} (${d['hardware_model']})'),
                  subtitle: Text('Status: ${d['online_status']} · Charging: ${d['charging_status']}'),
                ),
              );
            }),
          const SizedBox(height: 18),
          const Text('Station Subscription', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
          const SizedBox(height: 8),
          if (_currentSub != null)
            Card(
              child: ListTile(
                title: Text('${(_currentSub!['plan'] as Map?)?['name'] ?? 'Active Plan'}'),
                subtitle: Text('Status: ${_currentSub!['status']} · Renews: ${_currentSub!['renews_at'] ?? '—'}'),
                trailing: TextButton(
                  onPressed: () => _cancelSub(_currentSub!['uuid'] as String),
                  child: const Text('Cancel', style: TextStyle(color: Colors.red)),
                ),
              ),
            )
          else if (_plans.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Text('No subscription plans available.', style: TextStyle(color: Colors.black54)),
              ),
            )
          else
            ..._plans.map((p) => Card(
                  child: ListTile(
                    title: Text('${p['name']}'),
                    subtitle: Text('TZS ${p['monthly_fee_tzs']} / month'),
                    trailing: ElevatedButton(
                      onPressed: () => _subscribe(p['uuid'] as String),
                      child: const Text('Subscribe'),
                    ),
                  ),
                )),
          const SizedBox(height: 18),
          const Text('Recent Charging Activity', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
          const SizedBox(height: 8),
          if (_sessions.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Text('No charging sessions yet.', style: TextStyle(color: Colors.black54)),
              ),
            )
          else
            ..._sessions.map((s) => Card(
                  child: ListTile(
                    title: Text('${s['reference']} · TZS ${s['quoted_amount_tzs']}'),
                    subtitle: Text('${s['customer_name'] ?? 'Customer'} · ${s['device_serial'] ?? ''} · ${s['status']}'),
                  ),
                )),
        ],
      ),
    );
  }
}
