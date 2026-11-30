import 'package:flutter/material.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';
import '../../auth/models/auth_user.dart';
import '../../shared/screens/notifications_screen.dart';
import '../../shared/screens/profile_tab.dart';
import 'customer_charging_screen.dart';
import 'customer_history_screen.dart';

class CustomerShell extends StatefulWidget {
  final AuthUser user;
  final ApiClient apiClient;
  final VoidCallback onLogout;

  const CustomerShell({
    super.key,
    required this.user,
    required this.apiClient,
    required this.onLogout,
  });

  @override
  State<CustomerShell> createState() => _CustomerShellState();
}

class _CustomerShellState extends State<CustomerShell> {
  int _index = 0;

  @override
  Widget build(BuildContext context) {
    final pages = [
      CustomerChargingScreen(apiClient: widget.apiClient, user: widget.user),
      CustomerHistoryScreen(apiClient: widget.apiClient),
      ProfileTab(
        user: widget.user,
        apiClient: widget.apiClient,
        onLogout: widget.onLogout,
        roleLabel: 'Customer',
      ),
    ];

    return Scaffold(
      appBar: AppBar(
        title: const Text('SmartCharge Customer'),
        actions: [
          IconButton(
            tooltip: 'Notifications',
            icon: const Icon(Icons.notifications_outlined),
            onPressed: () {
              Navigator.of(context).push(
                MaterialPageRoute(
                  builder: (_) => NotificationsScreen(
                    apiClient: widget.apiClient,
                    rolePrefix: 'customer',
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
          NavigationDestination(icon: Icon(Icons.qr_code_scanner), label: 'Charge'),
          NavigationDestination(icon: Icon(Icons.receipt_long), label: 'Receipts'),
          NavigationDestination(icon: Icon(Icons.person), label: 'Profile'),
        ],
      ),
    );
  }
}
