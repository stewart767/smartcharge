import 'package:flutter/material.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/premium_widgets.dart';

class CustomerHistoryScreen extends StatefulWidget {
  final ApiClient apiClient;

  const CustomerHistoryScreen({super.key, required this.apiClient});

  @override
  State<CustomerHistoryScreen> createState() => _CustomerHistoryScreenState();
}

class _CustomerHistoryScreenState extends State<CustomerHistoryScreen> {
  List<Map<String, dynamic>> _sessions = [];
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
      final res = await widget.apiClient.get('/customer/sessions');
      setState(() {
        _sessions = (res['data'] as List<dynamic>? ?? []).cast<Map<String, dynamic>>();
      });
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _openReceipt(String sessionUuid) async {
    try {
      final res = await widget.apiClient.get('/customer/sessions/$sessionUuid/receipt');
      final receipt = res['receipt'] as Map<String, dynamic>? ?? {};
      if (!mounted) return;
      showModalBottomSheet<void>(
        context: context,
        isScrollControlled: true,
        backgroundColor: Colors.transparent,
        builder: (ctx) => Container(
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
          ),
          padding: const EdgeInsets.fromLTRB(22, 14, 22, 24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Center(
                child: Container(
                  width: 40,
                  height: 4,
                  decoration: BoxDecoration(
                    color: AppTheme.borderSubtle,
                    borderRadius: BorderRadius.circular(2),
                  ),
                ),
              ),
              const SizedBox(height: 16),
              Row(
                children: [
                  Container(
                    width: 42,
                    height: 42,
                    decoration: BoxDecoration(
                      color: AppTheme.mintSoft,
                      borderRadius: BorderRadius.circular(14),
                    ),
                    child: const Icon(Icons.receipt_long_rounded, color: AppTheme.smartGreenDark),
                  ),
                  const SizedBox(width: 12),
                  const Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'YaoYao Smart Charge Receipt',
                        style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800, color: AppTheme.textPrimary),
                      ),
                      Text(
                        'Verified Transaction Record',
                        style: TextStyle(fontSize: 12, color: AppTheme.textMuted),
                      ),
                    ],
                  ),
                ],
              ),
              const Divider(height: 28),
              _row('Reference', '${receipt['reference'] ?? '—'}'),
              _row('Station', '${receipt['station_name'] ?? '—'}'),
              _row('Service Tier', '${receipt['service_tier'] ?? '—'}'),
              _row('Energy Delivered', '${receipt['actual_energy_kwh'] ?? receipt['target_kwh'] ?? '0'} kWh'),
              _row('Rate', 'TZS ${receipt['rate_tzs_per_kwh'] ?? '—'} / kWh'),
              _row('Amount Paid', 'TZS ${receipt['quoted_amount_tzs'] ?? '0.00'}'),
              _row('Provider', '${receipt['payment_provider'] ?? '—'}'.toUpperCase()),
              _row('Payment Ref', '${receipt['payment_reference'] ?? '—'}'),
              if (receipt['duration_minutes'] != null)
                _row('Duration', '${receipt['duration_minutes']} min'),
              const SizedBox(height: 18),
              ElevatedButton(
                onPressed: () => Navigator.of(ctx).pop(),
                child: const Text('Close Receipt'),
              ),
            ],
          ),
        ),
      );
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
      }
    }
  }

  Widget _row(String label, String value) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: const TextStyle(color: AppTheme.textMuted, fontSize: 13)),
          Text(value, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: AppTheme.textPrimary)),
        ],
      ),
    );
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
      child: _sessions.isEmpty
          ? ListView(
              children: const [
                SizedBox(height: 120),
                Center(
                  child: Text('No charging sessions yet.', style: TextStyle(color: AppTheme.textMuted)),
                ),
              ],
            )
          : ListView.separated(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 20),
              itemCount: _sessions.length,
              separatorBuilder: (_, __) => const SizedBox(height: 10),
              itemBuilder: (context, index) {
                final s = _sessions[index];
                final status = (s['status'] as String?) ?? 'unknown';
                final completed = status == 'completed';
                return Card(
                  child: ListTile(
                    contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                    leading: Container(
                      width: 44,
                      height: 44,
                      decoration: BoxDecoration(
                        color: completed ? AppTheme.mintSoft : AppTheme.inputFill,
                        borderRadius: BorderRadius.circular(14),
                      ),
                      child: Icon(
                        completed ? Icons.receipt_long_rounded : Icons.ev_station_rounded,
                        color: completed ? AppTheme.smartGreenDark : AppTheme.navy900,
                      ),
                    ),
                    title: Text(
                      '${s['reference'] ?? 'Session'} · TZS ${s['quoted_amount_tzs'] ?? '0.00'}',
                      style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                    ),
                    subtitle: Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Row(
                        children: [
                          Text(
                            '${s['station_serial'] ?? 'Station'} · ${s['actual_energy_kwh'] ?? s['target_kwh'] ?? '0'} kWh',
                            style: const TextStyle(fontSize: 12, color: AppTheme.textMuted),
                          ),
                        ],
                      ),
                    ),
                    trailing: StatusPill(status: status),
                    onTap: completed && s['uuid'] != null
                        ? () => _openReceipt(s['uuid'] as String)
                        : null,
                  ),
                );
              },
            ),
    );
  }
}
