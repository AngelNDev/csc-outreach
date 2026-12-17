import 'package:shared_preferences/shared_preferences.dart';

class AppConfig {
  static const String _keyBaseUrl = 'api_base_url';
  // Default for local dev when running the PHP server via `php -S 0.0.0.0:8000`.
  // On Android emulator use http://10.0.2.2:8000/api.php
  // On a real device / deployed backend use your hosted URL.
  static const String defaultBaseUrl = 'http://10.0.2.2:8000/api.php';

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
}
