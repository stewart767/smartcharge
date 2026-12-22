import 'package:flutter/material.dart';
import 'core/config/app_config.dart';
import 'core/i18n/app_strings.dart';
import 'core/network/api_client.dart';
import 'core/storage/token_storage.dart';
import 'core/theme/app_theme.dart';
import 'features/agent/screens/agent_shell.dart';
import 'features/auth/models/auth_user.dart';
import 'features/auth/screens/login_screen.dart';
import 'features/auth/services/auth_service.dart';
import 'features/customer/screens/customer_shell.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await AppLocale.load();
  await AppConfig.load();
  runApp(SmartChargeApp());
}

class SmartChargeApp extends StatelessWidget {
  final ApiClient apiClient;
  final TokenStorage tokenStorage;
  final AuthUser? initialUser;

  SmartChargeApp({
    super.key,
    ApiClient? apiClient,
    TokenStorage? tokenStorage,
    this.initialUser,
  })  : apiClient = apiClient ?? ApiClient(),
        tokenStorage = tokenStorage ?? TokenStorage();

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<String>(
      valueListenable: AppLocale.current,
      builder: (context, _, __) => MaterialApp(
        title: 'SmartCharge Tanzania',
        theme: AppTheme.lightTheme,
        debugShowCheckedModeBanner: false,
        home: RoleRouter(
          apiClient: apiClient,
          authService: AuthService(apiClient: apiClient, tokenStorage: tokenStorage),
          initialUser: initialUser,
        ),
      ),
    );
  }
}

class RoleRouter extends StatefulWidget {
  final ApiClient apiClient;
  final AuthService authService;
  final AuthUser? initialUser;

  const RoleRouter({
    super.key,
    required this.apiClient,
    required this.authService,
    this.initialUser,
  });

  @override
  State<RoleRouter> createState() => _RoleRouterState();
}

class _RoleRouterState extends State<RoleRouter> {
  AuthUser? _user;
  bool _checkingSession = true;

  @override
  void initState() {
    super.initState();
    if (widget.initialUser != null) {
      _user = widget.initialUser;
      _checkingSession = false;
    } else {
      _restore();
    }
  }

  Future<void> _restore() async {
    final user = await widget.authService.restoreSession();
    if (mounted) {
      setState(() {
        _user = user;
        _checkingSession = false;
      });
    }
  }

  Future<void> _logout() async {
    await widget.authService.logout();
    if (mounted) {
      setState(() => _user = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_checkingSession) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }

    if (_user == null) {
      return LoginScreen(
        authService: widget.authService,
        onAuthenticated: (user) => setState(() => _user = user),
      );
    }

    return switch (_user!.role) {
      UserRole.agent => AgentShell(
          user: _user!,
          apiClient: widget.apiClient,
          onLogout: _logout,
          onUserUpdated: (updated) => setState(() => _user = updated),
        ),
      UserRole.customer => CustomerShell(
          user: _user!,
          apiClient: widget.apiClient,
          onLogout: _logout,
          onUserUpdated: (updated) => setState(() => _user = updated),
        ),
      UserRole.unknown => Scaffold(
          body: Center(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Text('Unsupported mobile role. Please use the Admin web console.'),
                const SizedBox(height: 12),
                ElevatedButton(onPressed: _logout, child: const Text('Sign Out')),
              ],
            ),
          ),
        ),
    };
  }
}
