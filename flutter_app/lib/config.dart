import 'package:shared_preferences/shared_preferences.dart';

class AppConfig {
  static const String _keyBaseUrl = 'api_base_url';
  static const String _keyToken = 'api_auth_token';
  // Deployed backend (Railway). Change in Settings if your deployment URL differs.
  // Local dev: http://10.0.2.2:8000/api.php (Android emulator) or http://127.0.0.1:8000/api.php (desktop/web).
  static const String defaultBaseUrl = 'https://csc-outreach-production.up.railway.app/api.php';

  static Future<String> getBaseUrl() async {
    final prefs = await SharedPreferences.getInstance();
    final v = prefs.getString(_keyBaseUrl);
    if (v == null || v.trim().isEmpty) return defaultBaseUrl;
    return v.trim();
  }

  static Future<void> setBaseUrl(String url) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_keyBaseUrl, url.trim());
  }

  static Future<String?> getToken() async {
    final prefs = await SharedPreferences.getInstance();
    final v = prefs.getString(_keyToken);
    if (v == null || v.trim().isEmpty) return null;
    return v;
  }

  static Future<void> setToken(String token) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_keyToken, token);
  }

  static Future<void> clearToken() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_keyToken);
  }
}
