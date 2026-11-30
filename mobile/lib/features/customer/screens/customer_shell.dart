import 'package:flutter/material.dart';
import '../../../core/network/api_client.dart';
import '../../../core/theme/app_theme.dart';
import '../../auth/models/auth_user.dart';
import 'customer_charging_screen.dart';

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
      Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Text('Charging & Swap Receipts for ${widget.user.name}'),
        ),
      ),
      ListView(
        padding: const EdgeInsets.all(16),
        children: [
          ListTile(title: Text(widget.user.name), subtitle: Text(widget.user.phone)),
          const SizedBox(height: 12),
          ElevatedButton(onPressed: widget.onLogout, child: const Text('Sign Out')),
        ],
      ),
    ];

    return Scaffold(
      appBar: AppBar(title: const Text('SmartCharge Customer')),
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
