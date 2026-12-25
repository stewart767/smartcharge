import 'package:shared_preferences/shared_preferences.dart';

class AppConfig {
  static const String _prefKey = 'sc_api_base_url';
  static const String _defaultApiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://smartcharge.yaoyao.co.tz/api/v1',
  );

  static String? _overrideBaseUrl;

  static String get apiBaseUrl =>
      (_overrideBaseUrl != null && _overrideBaseUrl!.trim().isNotEmpty)
          ? _overrideBaseUrl!.trim()
          : _defaultApiBaseUrl;

  static Future<void> load() async {
    final prefs = await SharedPreferences.getInstance();
    final saved = prefs.getString(_prefKey);
    if (saved != null && saved.trim().isNotEmpty) {
      _overrideBaseUrl = saved.trim();
    }
  }

  static Future<void> setApiBaseUrl(String url) async {
    final cleaned = url.trim().replaceAll(RegExp(r'/+$'), '');
    final prefs = await SharedPreferences.getInstance();
    if (cleaned.isEmpty) {
      _overrideBaseUrl = null;
      await prefs.remove(_prefKey);
    } else {
      _overrideBaseUrl = cleaned;
      await prefs.setString(_prefKey, cleaned);
    }
  }

  static const String currency = 'TZS';
}
