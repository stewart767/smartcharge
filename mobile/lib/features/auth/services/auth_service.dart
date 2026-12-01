import '../../../core/network/api_client.dart';
import '../../../core/storage/token_storage.dart';
import '../models/auth_user.dart';

class AuthService {
  final ApiClient apiClient;
  final TokenStorage tokenStorage;
  String? lastOtpPreview;

  AuthService({required this.apiClient, required this.tokenStorage});

  Future<AuthUser?> restoreSession() async {
    final token = await tokenStorage.getToken();
    if (token == null || token.isEmpty) return null;

    apiClient.setToken(token);
    try {
      final res = await apiClient.get('/auth/me');
      return AuthUser.fromJson(res['user'] as Map<String, dynamic>);
    } catch (_) {
      await tokenStorage.clear();
      apiClient.setToken(null);
      return null;
    }
  }

  Future<AuthUser> login(String phone, String password) async {
    final res = await apiClient.post('/auth/login', {
      'phone': phone.trim(),
      'password': password,
      'device_name': 'flutter-mobile',
    });

    final token = res['token'] as String;
    final user = AuthUser.fromJson(res['user'] as Map<String, dynamic>);

    apiClient.setToken(token);
    await tokenStorage.saveSession(token, user.role.name);
    return user;
  }

  Future<AuthUser> registerCustomer({
    required String name,
    required String phone,
    required String password,
    required String region,
  }) async {
    final res = await apiClient.post('/auth/register/customer', {
      'name': name.trim(),
      'phone': phone.trim(),
      'password': password,
      'password_confirmation': password,
      'region': region.trim(),
    });

    final token = res['token'] as String;
    final user = AuthUser.fromJson(res['user'] as Map<String, dynamic>);
    lastOtpPreview = res['otp_preview']?.toString();

    apiClient.setToken(token);
    await tokenStorage.saveSession(token, user.role.name);
    return user;
  }

  Future<AuthUser> registerAgent({
    required String name,
    required String phone,
    required String password,
    required String businessName,
    required String region,
  }) async {
    final res = await apiClient.post('/auth/register/agent', {
      'name': name.trim(),
      'phone': phone.trim(),
      'password': password,
      'password_confirmation': password,
      'business_name': businessName.trim(),
      'region': region.trim(),
    });

    final token = res['token'] as String;
    final user = AuthUser.fromJson(res['user'] as Map<String, dynamic>);
    lastOtpPreview = res['otp_preview']?.toString();

    apiClient.setToken(token);
    await tokenStorage.saveSession(token, user.role.name);
    return user;
  }

  Future<String?> sendVerificationOtp(String phone) async {
    final res = await apiClient.post('/auth/otp/send', {
      'phone': phone.trim(),
      'purpose': 'phone_verification',
    });
    lastOtpPreview = res['otp_preview']?.toString();
    return lastOtpPreview;
  }

  Future<void> verifyOtp(String phone, String code) async {
    await apiClient.post('/auth/otp/verify', {
      'phone': phone.trim(),
      'code': code.trim(),
    });
  }

  Future<String?> sendPasswordResetOtp(String phone) async {
    final res = await apiClient.post('/auth/otp/send', {
      'phone': phone.trim(),
      'purpose': 'password_reset',
    });
    return res['otp_preview'] as String?;
  }

  Future<void> resetPassword({
    required String phone,
    required String code,
    required String password,
  }) async {
    await apiClient.post('/auth/password/reset', {
      'phone': phone.trim(),
      'code': code.trim(),
      'password': password,
      'password_confirmation': password,
    });
  }

  Future<AuthUser> updateProfile({String? name, String? email}) async {
    final payload = <String, dynamic>{};
    if (name != null && name.trim().isNotEmpty) payload['name'] = name.trim();
    if (email != null) payload['email'] = email.trim().isEmpty ? null : email.trim();
    final res = await apiClient.put('/auth/me', payload);
    return AuthUser.fromJson(res['user'] as Map<String, dynamic>);
  }

  Future<void> logout() async {
    try {
      await apiClient.post('/auth/logout', {});
    } finally {
      await tokenStorage.clear();
      apiClient.setToken(null);
    }
  }
}
