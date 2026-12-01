import 'package:flutter/material.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/premium_widgets.dart';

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
  bool _hideBalance = false;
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
        Navigator.of(context).pop();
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

  void _openWithdrawalSheet() {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, sheetSetState) => Container(
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
          ),
          padding: EdgeInsets.fromLTRB(
            20,
            14,
            20,
            MediaQuery.of(ctx).viewInsets.bottom + 24,
          ),
          child: SingleChildScrollView(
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
                const Text(
                  'Request Payout',
                  style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: AppTheme.textPrimary),
                ),
                const SizedBox(height: 4),
                Text(
                  'Available: TZS ${_summary?['available_balance'] ?? '0.00'}',
                  style: const TextStyle(color: AppTheme.smartGreenDark, fontWeight: FontWeight.w600, fontSize: 13),
                ),
                const SizedBox(height: 16),
                TextField(
                  controller: _amountController,
                  keyboardType: TextInputType.number,
                  decoration: const InputDecoration(
                    labelText: 'Amount (TZS)',
                    prefixIcon: Icon(Icons.payments_outlined),
                  ),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _phoneController,
                  keyboardType: TextInputType.phone,
                  decoration: const InputDecoration(
                    labelText: 'Payout Phone (+255...)',
                    prefixIcon: Icon(Icons.phone_outlined),
                  ),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _provider,
                  decoration: const InputDecoration(labelText: 'Mobile Money Provider'),
                  items: const [
                    DropdownMenuItem(value: 'mpesa', child: Text('Vodacom M-Pesa')),
                    DropdownMenuItem(value: 'mixx', child: Text('Mixx by Yas')),
                    DropdownMenuItem(value: 'airtel', child: Text('Airtel Money')),
                  ],
                  onChanged: (v) {
                    setState(() => _provider = v ?? 'mpesa');
                    sheetSetState(() {});
                  },
                ),
                const SizedBox(height: 18),
                ElevatedButton(
                  onPressed: _withdraw,
                  child: const Text('Submit Withdrawal Request'),
                ),
              ],
            ),
          ),
        ),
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

    final s = _summary ?? {};
    final available = s['available_balance']?.toString() ?? '0.00';

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 6, 16, 20),
        children: [
          // Deep Forest-Emerald Wallet Hero Card (Reference 2 style)
          Container(
            padding: const EdgeInsets.all(20),
            decoration: BoxDecoration(
              gradient: const LinearGradient(
                colors: [AppTheme.forestDark, AppTheme.navy900],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
              borderRadius: BorderRadius.circular(24),
              boxShadow: [
                BoxShadow(
                  color: AppTheme.forestDark.withValues(alpha: 0.24),
                  blurRadius: 18,
                  offset: const Offset(0, 8),
                ),
              ],
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text(
                      'Wallet Balance',
                      style: TextStyle(color: Colors.white70, fontSize: 13, fontWeight: FontWeight.w500),
                    ),
                    ElevatedButton.icon(
                      onPressed: _openWithdrawalSheet,
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppTheme.smartGreen,
                        foregroundColor: AppTheme.navy950,
                        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                        textStyle: const TextStyle(fontWeight: FontWeight.w800, fontSize: 12),
                      ),
                      icon: const Icon(Icons.add_rounded, size: 16),
                      label: const Text('Withdraw'),
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                Row(
                  children: [
                    Text(
                      _hideBalance ? 'TZS ••••••' : 'TZS $available',
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 26,
                        fontWeight: FontWeight.w900,
                        letterSpacing: -0.5,
                      ),
                    ),
                    const SizedBox(width: 8),
                    IconButton(
                      visualDensity: VisualDensity.compact,
                      onPressed: () => setState(() => _hideBalance = !_hideBalance),
                      icon: Icon(
                        _hideBalance ? Icons.visibility_off_outlined : Icons.visibility_outlined,
                        color: Colors.white70,
                        size: 20,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                  decoration: BoxDecoration(
                    color: Colors.white.withValues(alpha: 0.08),
                    borderRadius: BorderRadius.circular(14),
                  ),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(
                        'Agent: ${s['agent_code'] ?? '—'}',
                        style: const TextStyle(color: Colors.white70, fontSize: 11, fontWeight: FontWeight.w600),
                      ),
                      StatusPill(status: '${s['agent_status'] ?? 'active'}'),
                    ],
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),

          // 2x2 Pastel KPI Grid (Reference 2 style)
          Row(
            children: [
              Expanded(
                child: _kpiTile(
                  'Virtual Escrow',
                  'TZS ${s['escrow_balance'] ?? '0.00'}',
                  Icons.lock_clock_rounded,
                  AppTheme.pastelPurple,
                  const Color(0xFF7C3AED),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: _kpiTile(
                  'Total Earned',
                  'TZS ${s['total_earned'] ?? '0.00'}',
                  Icons.trending_up_rounded,
                  AppTheme.pastelMint,
                  AppTheme.smartGreenDark,
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: _kpiTile(
                  'Electricity Cost',
                  'TZS ${s['total_electricity_deducted'] ?? '0.00'}',
                  Icons.bolt_rounded,
                  AppTheme.pastelAmber,
                  const Color(0xFFD97706),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: _kpiTile(
                  'Total Withdrawn',
                  'TZS ${s['total_withdrawn'] ?? '0.00'}',
                  Icons.outbox_rounded,
                  AppTheme.pastelBlue,
                  const Color(0xFF2563EB),
                ),
              ),
            ],
          ),

          const SizedBox(height: 22),
          const Text(
            'Withdrawal History',
            style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: AppTheme.textPrimary),
          ),
          const SizedBox(height: 10),
          if (_withdrawals.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Text('No withdrawal requests yet.', style: TextStyle(color: AppTheme.textMuted, fontSize: 13)),
              ),
            )
          else
            ..._withdrawals.map((w) => Card(
                  margin: const EdgeInsets.only(bottom: 10),
                  child: ListTile(
                    contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
                    title: Text(
                      'TZS ${w['amount']} · ${(w['provider'] ?? '').toString().toUpperCase()}',
                      style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                    ),
                    subtitle: Text('${w['reference']} · ${w['destination_phone']}', style: const TextStyle(fontSize: 12)),
                    trailing: StatusPill(status: '${w['status'] ?? 'pending'}'),
                  ),
                )),

          const SizedBox(height: 18),
          const Text(
            'Recent Wallet Transactions',
            style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: AppTheme.textPrimary),
          ),
          const SizedBox(height: 10),
          if (_transactions.isEmpty)
            const Card(
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Text('No wallet transactions yet.', style: TextStyle(color: AppTheme.textMuted, fontSize: 13)),
              ),
            )
          else
            ..._transactions.map((t) {
              final isCredit = t['direction'] == 'credit';
              return Card(
                margin: const EdgeInsets.only(bottom: 10),
                child: ListTile(
                  contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
                  leading: Container(
                    width: 40,
                    height: 40,
                    decoration: BoxDecoration(
                      color: isCredit ? AppTheme.mintSoft : const Color(0xFFFEE2E2),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Icon(
                      isCredit ? Icons.arrow_downward_rounded : Icons.arrow_upward_rounded,
                      color: isCredit ? AppTheme.smartGreenDark : const Color(0xFFB91C1C),
                      size: 20,
                    ),
                  ),
                  title: Text(
                    '${t['description'] ?? t['reference']}',
                    style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
                  ),
                  subtitle: Text(
                    '${t['bucket']} · Bal: TZS ${t['balance_after']}',
                    style: const TextStyle(fontSize: 11, color: AppTheme.textMuted),
                  ),
                  trailing: Text(
                    '${isCredit ? '+' : '-'}TZS ${t['amount']}',
                    style: TextStyle(
                      fontWeight: FontWeight.w800,
                      fontSize: 13,
                      color: isCredit ? AppTheme.smartGreenDark : const Color(0xFFB91C1C),
                    ),
                  ),
                ),
              );
            }),
        ],
      ),
    );
  }

  Widget _kpiTile(String label, String value, IconData icon, Color bg, Color accent) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: 34,
            height: 34,
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.8),
              borderRadius: BorderRadius.circular(10),
            ),
            child: Icon(icon, color: accent, size: 18),
          ),
          const SizedBox(height: 10),
          Text(label, style: const TextStyle(fontSize: 11, color: AppTheme.textMuted, fontWeight: FontWeight.w600)),
          const SizedBox(height: 2),
          Text(
            value,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w800, color: AppTheme.textPrimary),
          ),
        ],
      ),
    );
  }
}
