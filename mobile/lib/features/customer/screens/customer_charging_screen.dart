import 'package:flutter/material.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';
import '../../auth/models/auth_user.dart';

class CustomerChargingScreen extends StatefulWidget {
  final ApiClient apiClient;
  final AuthUser user;

  const CustomerChargingScreen({
    super.key,
    required this.apiClient,
    required this.user,
  });

  @override
  State<CustomerChargingScreen> createState() => _CustomerChargingScreenState();
}

class _CustomerChargingScreenState extends State<CustomerChargingScreen> {
  final _qrController = TextEditingController(text: 'SC-QR-SC-TZ-1001');
  final _kwhController = TextEditingController(text: '3.6');
  String _tier = 'standard_direct';
  String _provider = 'mpesa';
  String? _quotedAmount;
  String? _statusMessage;
  bool _loading = false;

  Future<void> _fetchQuote() async {
    setState(() {
      _loading = true;
      _statusMessage = null;
    });
    try {
      final res = await widget.apiClient.post('/charging/quote', {
        'service_tier': _tier,
        'target_kwh': double.tryParse(_kwhController.text) ?? 3.6,
      });
      setState(() => _quotedAmount = res['quoted_amount_tzs'].toString());
    } catch (e) {
      setState(() => _statusMessage = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _initiateCharging() async {
    setState(() {
      _loading = true;
      _statusMessage = null;
    });
    try {
      final res = await widget.apiClient.post('/charging/initiate', {
        'qr_code_payload': _qrController.text.trim(),
        'service_tier': _tier,
        'target_kwh': double.tryParse(_kwhController.text) ?? 3.6,
        'provider': _provider,
        'phone_number': widget.user.phone,
        'idempotency_key': 'mob-${DateTime.now().millisecondsSinceEpoch}',
      });
      setState(() {
        _statusMessage =
            'Session ${res['reference']} initiated. Confirm $_provider prompt on ${widget.user.phone}.';
      });
    } catch (e) {
      setState(() => _statusMessage = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Text(
                  'Scan Agent Box QR & Charge',
                  style: TextStyle(fontSize: 17, fontWeight: FontWeight.bold, color: AppTheme.navy900),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _qrController,
                  decoration: const InputDecoration(
                    labelText: 'Agent Box QR Code',
                    border: OutlineInputBorder(),
                  ),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _tier,
                  decoration: const InputDecoration(labelText: 'Service Tier', border: OutlineInputBorder()),
                  items: const [
                    DropdownMenuItem(value: 'standard_direct', child: Text('Standard Direct (630 TZS/kWh)')),
                    DropdownMenuItem(value: 'premium_direct', child: Text('Premium Direct (926 TZS/kWh)')),
                  ],
                  onChanged: (v) => setState(() => _tier = v ?? 'standard_direct'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _kwhController,
                  keyboardType: TextInputType.number,
                  decoration: const InputDecoration(
                    labelText: 'Target Energy (kWh)',
                    border: OutlineInputBorder(),
                  ),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _provider,
                  decoration: const InputDecoration(labelText: 'Mobile Money Provider', border: OutlineInputBorder()),
                  items: const [
                    DropdownMenuItem(value: 'mpesa', child: Text('Vodacom M-Pesa')),
                    DropdownMenuItem(value: 'mixx', child: Text('Mixx by Yas (Tigo Pesa)')),
                    DropdownMenuItem(value: 'airtel', child: Text('Airtel Money')),
                  ],
                  onChanged: (v) => setState(() => _provider = v ?? 'mpesa'),
                ),
                const SizedBox(height: 16),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton(
                        onPressed: _loading ? null : _fetchQuote,
                        child: const Text('Calculate TZS'),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: ElevatedButton(
                        onPressed: _loading ? null : _initiateCharging,
                        child: const Text('Pay & Charge'),
                      ),
                    ),
                  ],
                ),
                if (_quotedAmount != null) ...[
                  const SizedBox(height: 12),
                  Text(
                    'Estimated Total: TZS $_quotedAmount',
                    style: const TextStyle(fontWeight: FontWeight.bold, color: AppTheme.smartGreenDark),
                  ),
                ],
                if (_statusMessage != null) ...[
                  const SizedBox(height: 12),
                  Text(_statusMessage!, style: const TextStyle(fontSize: 13)),
                ],
              ],
            ),
          ),
        ),
      ],
    );
  }
}
