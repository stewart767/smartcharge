import 'dart:async';
import 'package:flutter/material.dart';
import '../../../core/i18n/app_strings.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/premium_widgets.dart';
import '../../shared/screens/report_incident_screen.dart';

class LiveChargingScreen extends StatefulWidget {
  final ApiClient apiClient;
  final String sessionUuid;
  final String reference;
  final String provider;
  final String phoneNumber;
  final String initialAmountTzs;
  final String initialTargetKwh;
  final bool enablePolling;

  const LiveChargingScreen({
    super.key,
    required this.apiClient,
    required this.sessionUuid,
    required this.reference,
    required this.provider,
    required this.phoneNumber,
    required this.initialAmountTzs,
    required this.initialTargetKwh,
    this.enablePolling = true,
  });

  @override
  State<LiveChargingScreen> createState() => _LiveChargingScreenState();
}

class _LiveChargingScreenState extends State<LiveChargingScreen> {
  Timer? _timer;
  Map<String, dynamic>? _session;
  bool _loading = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _fetchStatus();
    if (widget.enablePolling) {
      _timer = Timer.periodic(const Duration(seconds: 5), (_) => _fetchStatus());
    }
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _fetchStatus() async {
    if (_loading) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await widget.apiClient.get('/charging/sessions/${widget.sessionUuid}');
      if (!mounted) return;
      setState(() => _session = res);
      final status = (res['status'] as String?) ?? '';
      if (status == 'completed' || status == 'failed' || status == 'cancelled') {
        _timer?.cancel();
      }
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _stopCharging() async {
    try {
      await widget.apiClient.post('/charging/sessions/${widget.sessionUuid}/stop', {
        'reason': 'customer_requested',
      });
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Stop command sent to charging point.')),
      );
      _fetchStatus();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
      }
    }
  }

  Future<void> _openReceipt() async {
    try {
      final res = await widget.apiClient.get('/customer/sessions/${widget.sessionUuid}/receipt');
      final receipt = res['receipt'] as Map<String, dynamic>? ?? {};
      if (!mounted) return;
      showModalBottomSheet<void>(
        context: context,
        backgroundColor: Colors.transparent,
        builder: (ctx) => Container(
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
          ),
          padding: const EdgeInsets.all(22),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Text(
                'YaoYao Smart Charge Receipt',
                style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800),
              ),
              const Divider(height: 24),
              Text('Reference: ${receipt['reference'] ?? widget.reference}'),
              Text('Energy: ${receipt['actual_energy_kwh'] ?? '0'} kWh'),
              Text('Amount: TZS ${receipt['quoted_amount_tzs'] ?? widget.initialAmountTzs}'),
              const SizedBox(height: 16),
              ElevatedButton(
                onPressed: () => Navigator.of(ctx).pop(),
                child: const Text('Done'),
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

  @override
  Widget build(BuildContext context) {
    final status = (_session?['status'] as String?) ?? 'awaiting_payment';
    final targetKwh = double.tryParse('${_session?['target_kwh'] ?? widget.initialTargetKwh}') ?? 1.0;
    final actualKwh = double.tryParse('${_session?['actual_energy_kwh'] ?? '0'}') ?? 0.0;
    final amountTzs = '${_session?['quoted_amount_tzs'] ?? widget.initialAmountTzs}';
    final powerKw = '${_session?['current_power_kw'] ?? '0.0'}';
    final progress = targetKwh > 0 ? (actualKwh / targetKwh).clamp(0.0, 1.0) : 0.0;
    final isCompleted = status == 'completed';
    final isCharging = status == 'charging' || status == 'active' || status == 'authorized';

    final headline = isCompleted
        ? AppStrings.t('charging_completed')
        : isCharging
            ? AppStrings.t('charging_in_progress')
            : AppStrings.t('awaiting_payment');

    return Scaffold(
      backgroundColor: AppTheme.navy950,
      appBar: AppBar(
        backgroundColor: AppTheme.navy950,
        foregroundColor: Colors.white,
        title: Text(
          AppStrings.t('live_charging'),
          style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800),
        ),
      ),
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(20),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              // Top reference & status pill
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    widget.reference,
                    style: const TextStyle(color: Colors.white70, fontWeight: FontWeight.w600, fontSize: 13),
                  ),
                  StatusPill(status: status),
                ],
              ),
              const SizedBox(height: 24),

              // Circular EV energy gauge
              Center(
                child: SizedBox(
                  width: 210,
                  height: 210,
                  child: Stack(
                    alignment: Alignment.center,
                    children: [
                      SizedBox(
                        width: 210,
                        height: 210,
                        child: CircularProgressIndicator(
                          value: isCharging || isCompleted ? progress : null,
                          strokeWidth: 14,
                          backgroundColor: Colors.white12,
                          valueColor: const AlwaysStoppedAnimation<Color>(AppTheme.smartGreen),
                        ),
                      ),
                      Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(
                            isCompleted ? Icons.check_circle_rounded : Icons.bolt_rounded,
                            color: AppTheme.smartGreen,
                            size: 34,
                          ),
                          const SizedBox(height: 6),
                          Text(
                            '${actualKwh.toStringAsFixed(2)} kWh',
                            style: const TextStyle(
                              color: Colors.white,
                              fontSize: 26,
                              fontWeight: FontWeight.w900,
                            ),
                          ),
                          Text(
                            'of ${targetKwh.toStringAsFixed(1)} kWh',
                            style: const TextStyle(color: Colors.white60, fontSize: 12),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 24),

              Text(
                headline,
                textAlign: TextAlign.center,
                style: const TextStyle(
                  color: Colors.white,
                  fontSize: 18,
                  fontWeight: FontWeight.w800,
                ),
              ),
              const SizedBox(height: 6),
              Text(
                isCompleted
                    ? 'Energy delivered safely. Your receipt is ready.'
                    : 'Confirm ${widget.provider.toUpperCase()} prompt on ${widget.phoneNumber}. Status updates every 5s.',
                textAlign: TextAlign.center,
                style: const TextStyle(color: Colors.white60, fontSize: 12),
              ),
              const SizedBox(height: 24),

              // 3-column live telemetry cards
              Row(
                children: [
                  _darkMetric('Power', '$powerKw kW'),
                  const SizedBox(width: 10),
                  _darkMetric('Delivered', '${actualKwh.toStringAsFixed(2)} kWh'),
                  const SizedBox(width: 10),
                  _darkMetric('Amount', 'TZS $amountTzs'),
                ],
              ),

              if (_error != null) ...[
                const SizedBox(height: 14),
                Text(
                  _error!,
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: Colors.redAccent, fontSize: 12),
                ),
              ],

              const Spacer(),
              if (isCompleted)
                ElevatedButton.icon(
                  onPressed: _openReceipt,
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppTheme.smartGreen,
                    foregroundColor: AppTheme.navy950,
                  ),
                  icon: const Icon(Icons.receipt_long_rounded),
                  label: Text(AppStrings.t('view_receipt')),
                )
              else ...[
                if (isCharging) ...[
                  ElevatedButton.icon(
                    onPressed: _stopCharging,
                    style: ElevatedButton.styleFrom(
                      backgroundColor: Colors.redAccent,
                      foregroundColor: Colors.white,
                    ),
                    icon: const Icon(Icons.stop_circle_outlined),
                    label: const Text('Stop Charging'),
                  ),
                  const SizedBox(height: 10),
                ],
                Row(
                  children: [
                    Expanded(
                      child: ElevatedButton.icon(
                        onPressed: _loading ? null : _fetchStatus,
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppTheme.smartGreen,
                          foregroundColor: AppTheme.navy950,
                        ),
                        icon: const Icon(Icons.refresh_rounded),
                        label: Text(_loading ? '...' : AppStrings.t('refresh_status')),
                      ),
                    ),
                    const SizedBox(width: 10),
                    IconButton.outlined(
                      onPressed: () => Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) => ReportIncidentScreen(
                            apiClient: widget.apiClient,
                            chargingSessionUuid: widget.sessionUuid,
                          ),
                        ),
                      ),
                      color: Colors.white70,
                      icon: const Icon(Icons.report_problem_outlined),
                      tooltip: 'Report Problem',
                    ),
                  ],
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  Widget _darkMetric(String label, String value) {
    return Expanded(
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 14, horizontal: 10),
        decoration: BoxDecoration(
          color: Colors.white.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: Colors.white12),
        ),
        child: Column(
          children: [
            Text(label, style: const TextStyle(color: Colors.white60, fontSize: 11)),
            const SizedBox(height: 4),
            Text(
              value,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 13),
            ),
          ],
        ),
      ),
    );
  }
}
