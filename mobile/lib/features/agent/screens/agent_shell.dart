import 'package:flutter/material.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';
import '../../auth/models/auth_user.dart';
import '../../shared/screens/notifications_screen.dart';
import '../../shared/screens/profile_tab.dart';
import 'agent_operations_screen.dart';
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
      AgentOperationsScreen(apiClient: widget.apiClient),
      ProfileTab(
        user: widget.user,
        apiClient: widget.apiClient,
        onLogout: widget.onLogout,
        roleLabel: 'Agent',
      ),
    ];

    return Scaffold(
      appBar: AppBar(
        title: const Text('SmartCharge Agent'),
        actions: [
          IconButton(
            tooltip: 'Notifications',
            icon: const Icon(Icons.notifications_outlined),
            onPressed: () {
              Navigator.of(context).push(
                MaterialPageRoute(
                  builder: (_) => NotificationsScreen(
                    apiClient: widget.apiClient,
                    rolePrefix: 'agent',
                  ),
                ),
              );
            },
          ),
        ],
      ),
      body: pages[_index],
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        indicatorColor: AppTheme.smartGreen.withValues(alpha: 0.2),
        onDestinationSelected: (i) => setState(() => _index = i),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.account_balance_wallet), label: 'Earnings'),
          NavigationDestination(icon: Icon(Icons.ev_station), label: 'Station'),
          NavigationDestination(icon: Icon(Icons.person), label: 'Profile'),
        ],
      ),
    );
  }
}
