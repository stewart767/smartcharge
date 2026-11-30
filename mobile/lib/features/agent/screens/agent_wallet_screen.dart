import 'package:flutter/material.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';

class AgentWalletScreen extends StatefulWidget {
  final ApiClient apiClient;

  const AgentWalletScreen({super.key, required this.apiClient});

  @override
  State<AgentWalletScreen> createState() => _AgentWalletScreenState();
}

class _AgentWalletScreenState extends State<AgentWalletScreen> {
  Map<String, dynamic>? _summary;
  List<Map<String, dynamic>> _transactions = [];
  List<Map<String, dynamic>> _withdrawals = [];
  String? _error;
  bool _loading = true;
  final _amountController = TextEditingController();
  final _phoneController = TextEditingController();
  String _provider = 'mpesa';

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _amountController.dispose();
    _phoneController.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final results = await Future.wait([
        widget.apiClient.get('/agent/finance/summary'),
        widget.apiClient.get('/agent/finance/transactions'),
        widget.apiClient.get('/agent/finance/withdrawals'),
      ]);
      setState(() {
        _summary = results[0];
        _transactions = (results[1]['data'] as List<dynamic>? ?? []).cast<Map<String, dynamic>>();
        _withdrawals = (results[2]['data'] as List<dynamic>? ?? []).cast<Map<String, dynamic>>();
      });
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _withdraw() async {
    try {
      await widget.apiClient.post('/agent/finance/withdrawals', {
        'amount': double.tryParse(_amountController.text) ?? 0,
        'destination_phone': _phoneController.text.trim(),
        'provider': _provider,
      });
      _amountController.clear();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Withdrawal request submitted for admin approval.')),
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
    if (_error != null) return Center(child: Text(_error!));

    final s = _summary ?? {};
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          _metricCard('Available Balance', 'TZS ${s['available_balance'] ?? '0.00'}', AppTheme.smartGreenDark),
          _metricCard('Virtual Escrow Held', 'TZS ${s['escrow_balance'] ?? '0.00'}', AppTheme.navy900),
          _metricCard('Total Net Earned', 'TZS ${s['total_earned'] ?? '0.00'}', AppTheme.navy800),
          _metricCard('Electricity Deducted', 'TZS ${s['total_electricity_deducted'] ?? '0.00'}', Colors.deepOrange),
          const SizedBox(height: 16),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Text('Request Withdrawal', style: TextStyle(fontWeight: FontWeight.bold)),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _amountController,
                    keyboardType: TextInputType.number,
                    decoration: const InputDecoration(labelText: 'Amount (TZS)', border: OutlineInputBorder()),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _phoneController,
                    keyboardType: TextInputType.phone,
                    decoration: const InputDecoration(labelText: 'Payout Phone (+255...)', border: OutlineInputBorder()),
                  ),
                  const SizedBox(height: 12),
                  DropdownButtonFormField<String>(
                    initialValue: _provider,
                    decoration: const InputDecoration(labelText: 'Provider', border: OutlineInputBorder()),
                    items: const [
                      DropdownMenuItem(value: 'mpesa', child: Text('M-Pesa')),
                      DropdownMenuItem(value: 'mixx', child: Text('Mixx by Yas')),
                      DropdownMenuItem(value: 'airtel', child: Text('Airtel Money')),
                    ],
                    onChanged: (v) => setState(() => _provider = v ?? 'mpesa'),
                  ),
                  const SizedBox(height: 14),
                  ElevatedButton(onPressed: _withdraw, child: const Text('Submit Withdrawal Request')),
                ],
              ),
            ),
          ),
          const SizedBox(height: 18),
          const Text('Withdrawal History', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
          const SizedBox(height: 8),
          if (_withdrawals.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(14),
                child: Text('No withdrawal requests yet.', style: TextStyle(color: Colors.black54)),
              ),
            )
          else
            ..._withdrawals.map((w) => Card(
                  child: ListTile(
                    title: Text('TZS ${w['amount']} · ${(w['provider'] ?? '').toString().toUpperCase()}'),
                    subtitle: Text('${w['reference']} · ${w['destination_phone']}'),
                    trailing: Text(
                      '${w['status']}',
                      style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 12),
                    ),
                  ),
                )),
          const SizedBox(height: 18),
          const Text('Recent Wallet Transactions', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
          const SizedBox(height: 8),
          if (_transactions.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(14),
                child: Text('No wallet transactions yet.', style: TextStyle(color: Colors.black54)),
              ),
            )
          else
            ..._transactions.map((t) {
              final isCredit = t['direction'] == 'credit';
              return Card(
                child: ListTile(
                  title: Text('${t['description'] ?? t['reference']}'),
                  subtitle: Text('${t['bucket']} · Balance: TZS ${t['balance_after']}'),
                  trailing: Text(
                    '${isCredit ? '+' : '-'}TZS ${t['amount']}',
                    style: TextStyle(
                      fontWeight: FontWeight.bold,
                      color: isCredit ? AppTheme.smartGreenDark : Colors.red,
                    ),
                  ),
                ),
              );
            }),
        ],
      ),
    );
  }

  Widget _metricCard(String label, String value, Color color) {
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: ListTile(
        title: Text(label, style: const TextStyle(fontSize: 12, color: Colors.black54)),
        trailing: Text(value, style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold, color: color)),
      ),
    );
  }
}
