import 'package:flutter/material.dart';
import '../../../core/i18n/app_strings.dart';
import '../../../core/network/api_client.dart';
import '../../../core/widgets/premium_widgets.dart';
import '../../auth/models/auth_user.dart';
import '../../shared/screens/notifications_screen.dart';
import '../../shared/screens/profile_tab.dart';
import 'agent_operations_screen.dart';
import 'agent_wallet_screen.dart';

class AgentShell extends StatefulWidget {
  final AuthUser user;
  final ApiClient apiClient;
  final VoidCallback onLogout;
  final ValueChanged<AuthUser>? onUserUpdated;

  const AgentShell({
    super.key,
    required this.user,
    required this.apiClient,
    required this.onLogout,
    this.onUserUpdated,
  });

  @override
  State<AgentShell> createState() => _AgentShellState();
}

class _AgentShellState extends State<AgentShell> {
  int _index = 0;

  void _openNotifications() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => NotificationsScreen(
          apiClient: widget.apiClient,
          rolePrefix: 'agent',
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final pages = [
      AgentWalletScreen(apiClient: widget.apiClient),
      AgentOperationsScreen(apiClient: widget.apiClient),
      ProfileTab(
        user: widget.user,
        apiClient: widget.apiClient,
        onLogout: widget.onLogout,
        onUserUpdated: widget.onUserUpdated,
        roleLabel: 'Agent',
      ),
    ];

    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: Column(
          children: [
            GreetingHeader(
              name: widget.user.name,
              roleBadge: 'YaoYao Smart Charge Agent',
              onNotificationsTap: _openNotifications,
            ),
            Expanded(child: pages[_index]),
          ],
        ),
      ),
      bottomNavigationBar: FloatingPillNavBar(
        currentIndex: _index,
        onTap: (i) => setState(() => _index = i),
        items: [
          FloatingPillNavItem(
            icon: Icons.account_balance_wallet_outlined,
            activeIcon: Icons.account_balance_wallet_rounded,
            label: AppStrings.t('earnings'),
          ),
          FloatingPillNavItem(
            icon: Icons.ev_station_outlined,
            activeIcon: Icons.ev_station_rounded,
            label: AppStrings.t('station'),
          ),
          FloatingPillNavItem(
            icon: Icons.person_outline_rounded,
            activeIcon: Icons.person_rounded,
            label: AppStrings.t('profile'),
          ),
        ],
      ),
    );
  }
}
