import 'package:flutter/material.dart';
import '../models/auth_user.dart';
import '../services/auth_service.dart';

class RegisterScreen extends StatefulWidget {
  final AuthService authService;
  final void Function(AuthUser user) onAuthenticated;

  const RegisterScreen({
    super.key,
    required this.authService,
    required this.onAuthenticated,
  });

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  bool _isAgent = false;
  final _nameController = TextEditingController();
  final _phoneController = TextEditingController();
  final _passwordController = TextEditingController();
  final _businessController = TextEditingController();
  final _regionController = TextEditingController(text: 'Dar es Salaam');
  bool _loading = false;
  String? _error;

  Future<void> _submit() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final user = _isAgent
          ? await widget.authService.registerAgent(
              name: _nameController.text,
              phone: _phoneController.text,
              password: _passwordController.text,
              businessName: _businessController.text,
              region: _regionController.text,
            )
          : await widget.authService.registerCustomer(
              name: _nameController.text,
              phone: _phoneController.text,
              password: _passwordController.text,
              region: _regionController.text,
            );
      if (mounted) {
        Navigator.of(context).pop();
        widget.onAuthenticated(user);
      }
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Create Account')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            SegmentedButton<bool>(
              segments: const [
                ButtonSegment(value: false, label: Text('EV Customer')),
                ButtonSegment(value: true, label: Text('Charging Agent')),
              ],
              selected: {_isAgent},
              onSelectionChanged: (val) => setState(() => _isAgent = val.first),
            ),
            const SizedBox(height: 16),
            TextField(
              controller: _nameController,
              decoration: const InputDecoration(labelText: 'Full Name', border: OutlineInputBorder()),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _phoneController,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(labelText: 'Phone (+255...)', border: OutlineInputBorder()),
            ),
            const SizedBox(height: 12),
            if (_isAgent) ...[
              TextField(
                controller: _businessController,
                decoration: const InputDecoration(labelText: 'Business / Station Name', border: OutlineInputBorder()),
              ),
              const SizedBox(height: 12),
            ],
            TextField(
              controller: _regionController,
              decoration: const InputDecoration(labelText: 'Region', border: OutlineInputBorder()),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _passwordController,
              obscureText: true,
              decoration: const InputDecoration(labelText: 'Password (min 8 chars)', border: OutlineInputBorder()),
            ),
            if (_error != null) ...[
              const SizedBox(height: 12),
              Text(_error!, style: const TextStyle(color: Colors.red, fontSize: 12)),
            ],
            const SizedBox(height: 20),
            ElevatedButton(
              onPressed: _loading ? null : _submit,
              child: Text(_loading ? 'Creating account...' : 'Register'),
            ),
          ],
        ),
      ),
    );
  }
}
