import 'package:flutter/material.dart';
import '../../../core/theme/app_theme.dart';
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
  bool _obscure = true;
  bool _loading = false;
  String? _error;

  // Step 2: OTP verification after account creation
  AuthUser? _createdUser;
  final _otpController = TextEditingController();
  String? _otpHint;

  final _nameController = TextEditingController();
  final _phoneController = TextEditingController();
  final _passwordController = TextEditingController();
  final _businessController = TextEditingController();
  final _regionController = TextEditingController(text: 'Dar es Salaam');

  @override
  void dispose() {
    _nameController.dispose();
    _phoneController.dispose();
    _passwordController.dispose();
    _businessController.dispose();
    _regionController.dispose();
    _otpController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_nameController.text.trim().isEmpty ||
        _phoneController.text.trim().isEmpty ||
        _passwordController.text.length < 8) {
      setState(() => _error = 'Enter your name, phone number, and a password (min 8 chars).');
      return;
    }
    if (_isAgent && _businessController.text.trim().isEmpty) {
      setState(() => _error = 'Please enter your business or charging station name.');
      return;
    }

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
        setState(() {
          _createdUser = user;
          _otpHint = widget.authService.lastOtpPreview;
        });
      }
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _verifyOtp() async {
    final user = _createdUser;
    if (user == null) return;
    if (_otpController.text.trim().length != 6) {
      setState(() => _error = 'Please enter the 6-digit verification code.');
      return;
    }

    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      await widget.authService.verifyOtp(user.phone, _otpController.text);
      if (mounted) {
        Navigator.of(context).pop();
        widget.onAuthenticated(
          AuthUser(
            uuid: user.uuid,
            name: user.name,
            phone: user.phone,
            email: user.email,
            role: user.role,
            phoneVerified: true,
          ),
        );
      }
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _resendOtp() async {
    final user = _createdUser;
    if (user == null) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final preview = await widget.authService.sendVerificationOtp(user.phone);
      if (mounted) {
        setState(() => _otpHint = preview);
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('New verification code sent.')),
        );
      }
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _skipOtp() {
    final user = _createdUser;
    if (user == null) return;
    Navigator.of(context).pop();
    widget.onAuthenticated(user);
  }

  @override
  Widget build(BuildContext context) {
    final inOtpStep = _createdUser != null;

    return Scaffold(
      backgroundColor: AppTheme.navy950,
      body: Container(
        decoration: const BoxDecoration(
          gradient: LinearGradient(
            colors: [AppTheme.navy950, AppTheme.forestDark],
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
          ),
        ),
        child: SafeArea(
          bottom: false,
          child: Column(
            children: [
              // Header
              Padding(
                padding: const EdgeInsets.fromLTRB(12, 8, 20, 20),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        IconButton(
                          onPressed: () => Navigator.of(context).pop(),
                          icon: const Icon(Icons.arrow_back_ios_new_rounded, color: Colors.white, size: 20),
                        ),
                        const SizedBox(width: 4),
                        Text(
                          inOtpStep ? 'Verify Phone' : 'Create Account',
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 20,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ],
                    ),
                    Padding(
                      padding: const EdgeInsets.only(left: 16, top: 6),
                      child: Text(
                        inOtpStep
                            ? 'Enter the 6-digit code sent to ${_createdUser!.phone}'
                            : 'Join SmartCharge Tanzania as an EV Rider or Station Agent.',
                        style: const TextStyle(color: Colors.white70, fontSize: 13),
                      ),
                    ),
                  ],
                ),
              ),

              // White rounded form sheet
              Expanded(
                child: Container(
                  width: double.infinity,
                  decoration: const BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.vertical(top: Radius.circular(32)),
                  ),
                  child: SingleChildScrollView(
                    padding: const EdgeInsets.fromLTRB(24, 24, 24, 32),
                    child: inOtpStep ? _buildOtpForm() : _buildRegisterForm(),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildRegisterForm() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // Modern pill role selector
        Container(
          padding: const EdgeInsets.all(4),
          decoration: BoxDecoration(
            color: AppTheme.inputFill,
            borderRadius: BorderRadius.circular(28),
          ),
          child: Row(
            children: [
              _roleToggle(false, Icons.electric_moped_rounded, 'EV Customer'),
              _roleToggle(true, Icons.ev_station_rounded, 'Station Agent'),
            ],
          ),
        ),
        const SizedBox(height: 18),
        TextField(
          controller: _nameController,
          decoration: const InputDecoration(
            labelText: 'Full Name',
            prefixIcon: Icon(Icons.person_outline),
          ),
        ),
        const SizedBox(height: 12),
        TextField(
          controller: _phoneController,
          keyboardType: TextInputType.phone,
          decoration: const InputDecoration(
            labelText: 'Phone Number (+255...)',
            prefixIcon: Icon(Icons.phone_outlined),
          ),
        ),
        const SizedBox(height: 12),
        if (_isAgent) ...[
          TextField(
            controller: _businessController,
            decoration: const InputDecoration(
              labelText: 'Business / Station Name',
              prefixIcon: Icon(Icons.storefront_outlined),
            ),
          ),
          const SizedBox(height: 12),
        ],
        TextField(
          controller: _regionController,
          decoration: const InputDecoration(
            labelText: 'Region',
            prefixIcon: Icon(Icons.location_on_outlined),
          ),
        ),
        const SizedBox(height: 12),
        TextField(
          controller: _passwordController,
          obscureText: _obscure,
          decoration: InputDecoration(
            labelText: 'Password (min 8 chars)',
            prefixIcon: const Icon(Icons.lock_outline),
            suffixIcon: IconButton(
              icon: Icon(_obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined),
              onPressed: () => setState(() => _obscure = !_obscure),
            ),
          ),
        ),
        if (_error != null) ...[
          const SizedBox(height: 14),
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: const Color(0xFFFEE2E2),
              borderRadius: BorderRadius.circular(14),
            ),
            child: Text(_error!, style: const TextStyle(color: Color(0xFFB91C1C), fontSize: 12)),
          ),
        ],
        const SizedBox(height: 22),
        ElevatedButton(
          onPressed: _loading ? null : _submit,
          child: Text(_loading ? 'Creating account...' : 'Create Account'),
        ),
      ],
    );
  }

  Widget _buildOtpForm() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (_otpHint != null) ...[
          Container(
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: AppTheme.mintSoft,
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: AppTheme.mintBorder),
            ),
            child: Text(
              'Pilot OTP preview code: $_otpHint',
              style: const TextStyle(color: AppTheme.forestDark, fontWeight: FontWeight.w700, fontSize: 13),
            ),
          ),
          const SizedBox(height: 16),
        ],
        TextField(
          controller: _otpController,
          keyboardType: TextInputType.number,
          maxLength: 6,
          textAlign: TextAlign.center,
          style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800, letterSpacing: 6),
          decoration: const InputDecoration(
            labelText: '6-Digit Verification Code',
            hintText: '000000',
          ),
        ),
        if (_error != null) ...[
          const SizedBox(height: 10),
          Text(_error!, style: const TextStyle(color: Color(0xFFB91C1C), fontSize: 12)),
        ],
        const SizedBox(height: 16),
        ElevatedButton(
          onPressed: _loading ? null : _verifyOtp,
          child: Text(_loading ? 'Verifying...' : 'Verify & Continue'),
        ),
        const SizedBox(height: 10),
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            TextButton(
              onPressed: _loading ? null : _resendOtp,
              child: const Text('Resend Code', style: TextStyle(color: AppTheme.smartGreenDark)),
            ),
            TextButton(
              onPressed: _loading ? null : _skipOtp,
              child: const Text('Verify Later', style: TextStyle(color: AppTheme.textMuted)),
            ),
          ],
        ),
      ],
    );
  }

  Widget _roleToggle(bool isAgent, IconData icon, String label) {
    final active = _isAgent == isAgent;
    return Expanded(
      child: GestureDetector(
        onTap: () => setState(() => _isAgent = isAgent),
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 160),
          padding: const EdgeInsets.symmetric(vertical: 11),
          decoration: BoxDecoration(
            color: active ? AppTheme.navy900 : Colors.transparent,
            borderRadius: BorderRadius.circular(24),
          ),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(icon, size: 17, color: active ? AppTheme.smartGreen : AppTheme.textMuted),
              const SizedBox(width: 6),
              Text(
                label,
                style: TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w700,
                  color: active ? Colors.white : AppTheme.textMuted,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
