import 'dart:convert';
import 'package:http/http.dart' as http;
import '../config.dart';
import '../models/professor.dart';

class ApiException implements Exception {
  final String message;
  final int? statusCode;
  ApiException(this.message, {this.statusCode});
  @override
  String toString() => message;
}

class AuthException extends ApiException {
  AuthException(super.message) : super(statusCode: 401);
}

class ApiService {
  String baseUrl;
  String? token;
  ApiService(this.baseUrl, {this.token});

  static Future<ApiService> create() async {
    final url = await AppConfig.getBaseUrl();
    final token = await AppConfig.getToken();
    return ApiService(url, token: token);
  }

  Future<void> updateBaseUrl(String url) async {
    baseUrl = url.trim();
    await AppConfig.setBaseUrl(baseUrl);
  }

  Future<void> setToken(String? value) async {
    token = value;
    if (value == null || value.isEmpty) {
      await AppConfig.clearToken();
    } else {
      await AppConfig.setToken(value);
    }
  }

  Map<String, String> _headers({bool json = false}) {
    final h = <String, String>{};
    if (json) h['Content-Type'] = 'application/json';
    if (token != null && token!.isNotEmpty) h['Authorization'] = 'Bearer $token';
    return h;
  }

  Uri _uri(String action, [Map<String, String>? params]) {
    final qp = <String, String>{'action': action, ...?params};
    final base = Uri.parse(baseUrl);
    return base.replace(queryParameters: {...base.queryParameters, ...qp});
  }

  Future<Map<String, dynamic>> _get(String action, [Map<String, String>? params]) async {
    final res = await http.get(_uri(action, params), headers: _headers()).timeout(const Duration(seconds: 30));
    return _decode(res);
  }

  Future<Map<String, dynamic>> _post(String action, {Map<String, String>? fields, Map<String, dynamic>? jsonBody}) async {
    final uri = _uri(action);
    http.Response res;
    if (jsonBody != null) {
      res = await http
          .post(uri, headers: _headers(json: true), body: jsonEncode(jsonBody))
          .timeout(const Duration(seconds: 60));
    } else {
      res = await http.post(uri, headers: _headers(), body: fields).timeout(const Duration(seconds: 60));
    }
    return _decode(res);
  }

  Map<String, dynamic> _decode(http.Response res) {
    Map<String, dynamic> data;
    try {
      final decoded = jsonDecode(res.body);
      if (decoded is Map<String, dynamic>) {
        data = decoded;
      } else {
        throw ApiException('Unexpected response from server.');
      }
    } catch (e) {
      if (e is ApiException) rethrow;
      throw ApiException('Invalid server response (${res.statusCode}).');
    }
    if (res.statusCode == 401) {
      throw AuthException((data['error'] ?? 'Unauthorized').toString());
    }
    if (res.statusCode >= 400) {
      throw ApiException((data['error'] ?? 'Request failed').toString(), statusCode: res.statusCode);
    }
    return data;
  }

  Future<void> login(String username, String password) async {
    final data = await _post('login', jsonBody: {'username': username, 'password': password});
    if (data['ok'] != true) {
      throw ApiException((data['error'] ?? 'Login failed').toString());
    }
    final t = (data['token'] ?? '').toString();
    if (t.isEmpty) throw ApiException('Login failed: missing token.');
    await setToken(t);
  }

  Future<void> logout() async {
    try {
      await _post('logout');
    } catch (_) {
      // Ignore network/logout errors; local token clear is enough.
    }
    await setToken(null);
  }

  Future<DashboardStats> fetchStats() async {
    final data = await _get('stats');
    return DashboardStats.fromJson(data);
  }

  Future<QuotaStatus> fetchQuota() async {
    final data = await _get('quota_status');
    return QuotaStatus.fromJson(data);
  }

  Future<ProfessorsPage> fetchProfessors({
    required String filter,
    required String search,
    required String uni,
    required String region,
    required String country,
    required String sort,
    required int offset,
    int limit = 48,
  }) async {
    final data = await _get('professors', {
      'filter': filter,
      'search': search,
      'uni': uni,
      'region': region,
      'country': country,
      'sort': sort,
      'offset': '$offset',
      'limit': '$limit',
    });
    if (data['ok'] != true) {
      throw ApiException((data['error'] ?? 'Failed to load professors').toString());
    }
    final items = (data['items'] as List? ?? [])
        .whereType<Map>()
        .map((e) => Professor.fromJson(Map<String, dynamic>.from(e)))
        .toList();
    int n(dynamic v) => v is int ? v : int.tryParse('${v ?? 0}') ?? 0;
    return ProfessorsPage(
      items: items,
      more: data['more'] == true,
      total: n(data['total']),
      loaded: n(data['loaded']),
      offset: n(data['offset']),
    );
  }

  Future<List<String>> fetchUniversities() async {
    final data = await _get('universities');
    final list = (data['universities'] as List? ?? []);
    return list
        .whereType<Map>()
        .map((e) => (e['name'] ?? '').toString())
        .where((e) => e.isNotEmpty)
        .toList();
  }

  Future<Map<String, dynamic>> preview(String id) async {
    final data = await _post('preview', fields: {'id': id});
    if (data['ok'] != true) throw ApiException((data['error'] ?? 'Preview failed').toString());
    return data;
  }

  Future<Map<String, dynamic>> previewFollowup(String id) async {
    final data = await _post('preview_followup', fields: {'id': id});
    if (data['ok'] != true) throw ApiException((data['error'] ?? 'Preview failed').toString());
    return data;
  }

  Future<void> send(String id) async {
    final data = await _post('send', fields: {'id': id});
    if (data['ok'] != true) throw ApiException((data['error'] ?? 'Send failed').toString());
  }

  Future<void> sendFollowup(String id) async {
    final data = await _post('send_followup', fields: {'id': id});
    if (data['ok'] != true) throw ApiException((data['error'] ?? 'Follow-up failed').toString());
  }

  Future<Map<String, dynamic>> updateStatus(String id, String status) async {
    final data = await _post('update_status', jsonBody: {'id': id, 'status': status});
    if (data['ok'] != true) throw ApiException((data['error'] ?? 'Update failed').toString());
    return data;
  }

  Future<Map<String, dynamic>> fetchSendCounts({required String search, required String uni, required String region, required String country}) async {
    return _get('send_counts', {
      'filter': 'all',
      'search': search,
      'uni': uni,
      'region': region,
      'country': country,
    });
  }

  Future<Map<String, dynamic>> resetQuota() async {
    final data = await _post('reset_quota');
    if (data['ok'] != true) throw ApiException((data['error'] ?? 'Reset failed').toString());
    return data;
  }

  Future<Map<String, dynamic>> testSmtp() async {
    return _post('test_smtp');
  }

  Future<Map<String, dynamic>> getSettings() async {
    return _get('settings');
  }

  Future<void> saveSettings(Map<String, dynamic> settings) async {
    final data = await _post('save_settings', jsonBody: settings);
    if (data['ok'] != true) throw ApiException((data['error'] ?? 'Save failed').toString());
  }
}
