import 'package:flutter/material.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';
import '../../auth/models/auth_user.dart';
import 'agent_wallet_screen.dart';

class AgentShell extends StatefulWidget {
  final AuthUser user;
  final ApiClient apiClient;
  final VoidCallback onLogout;

  const AgentShell({
    super.key,
    required this.user,
    required this.apiClient,
    required this.onLogout,
  });

  @override
  State<AgentShell> createState() => _AgentShellState();
}

class _AgentShellState extends State<AgentShell> {
  int _index = 0;

  @override
  Widget build(BuildContext context) {
    final pages = [
      AgentWalletScreen(apiClient: widget.apiClient),
      Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Text('Battery Swap & Recharge Operations for ${widget.user.name}'),
        ),
      ),
      ListView(
        padding: const EdgeInsets.all(16),
        children: [
          ListTile(title: Text(widget.user.name), subtitle: Text('Agent · ${widget.user.phone}')),
          const SizedBox(height: 12),
          ElevatedButton(onPressed: widget.onLogout, child: const Text('Sign Out')),
        ],
      ),
    ];

    return Scaffold(
      appBar: AppBar(title: const Text('SmartCharge Agent')),
      body: pages[_index],
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        indicatorColor: AppTheme.smartGreen.withValues(alpha: 0.2),
        onDestinationSelected: (i) => setState(() => _index = i),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.account_balance_wallet), label: 'Earnings'),
          NavigationDestination(icon: Icon(Icons.battery_charging_full), label: 'Swaps'),
          NavigationDestination(icon: Icon(Icons.person), label: 'Profile'),
        ],
      ),
    );
  }
}
