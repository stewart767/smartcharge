import 'package:flutter/material.dart';
import '../../../core/i18n/app_strings.dart';
import '../../../core/network/api_client.dart';
import '../../../core/widgets/premium_widgets.dart';
import '../../auth/models/auth_user.dart';
import '../../shared/screens/notifications_screen.dart';
import '../../shared/screens/profile_tab.dart';
import 'customer_charging_screen.dart';
import 'customer_history_screen.dart';
import 'explore_stations_screen.dart';

class CustomerShell extends StatefulWidget {
  final AuthUser user;
  final ApiClient apiClient;
  final VoidCallback onLogout;
  final ValueChanged<AuthUser>? onUserUpdated;

  const CustomerShell({
    super.key,
    required this.user,
    required this.apiClient,
    required this.onLogout,
    this.onUserUpdated,
  });

  @override
  State<CustomerShell> createState() => _CustomerShellState();
}

class _CustomerShellState extends State<CustomerShell> {
  int _index = 0;

  void _openNotifications() {
    Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => NotificationsScreen(
          apiClient: widget.apiClient,
          rolePrefix: 'customer',
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final pages = [
      CustomerChargingScreen(
        apiClient: widget.apiClient,
        user: widget.user,
        onOpenReceipts: () => setState(() => _index = 2),
      ),
      ExploreStationsScreen(apiClient: widget.apiClient),
      CustomerHistoryScreen(apiClient: widget.apiClient),
      ProfileTab(
        user: widget.user,
        apiClient: widget.apiClient,
        onLogout: widget.onLogout,
        onUserUpdated: widget.onUserUpdated,
        roleLabel: 'Customer',
      ),
    ];

    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: Column(
          children: [
            GreetingHeader(
              name: widget.user.name,
              roleBadge: 'YaoYao Smart Charge Customer',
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
            icon: Icons.bolt_outlined,
            activeIcon: Icons.bolt_rounded,
            label: AppStrings.t('charge'),
          ),
          const FloatingPillNavItem(
            icon: Icons.explore_outlined,
            activeIcon: Icons.explore_rounded,
            label: 'Explore',
          ),
          FloatingPillNavItem(
            icon: Icons.receipt_long_outlined,
            activeIcon: Icons.receipt_long_rounded,
            label: AppStrings.t('receipts'),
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
