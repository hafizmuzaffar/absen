import 'dart:async';
import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

class ApiException implements Exception {
  final int statusCode;
  final String message;

  const ApiException(this.statusCode, this.message);

  bool get isUnauthorized => statusCode == 401;

  @override
  String toString() => message;
}

class ApiService {
  static const String baseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://10.0.2.2:8000/api',
  );

  static const Duration _timeout = Duration(seconds: 15);

  static Future<bool> hasToken() async {
    final prefs = await SharedPreferences.getInstance();
    final token = prefs.getString('token');
    return token != null && token.isNotEmpty;
  }

  static Future<void> clearSession() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('token');
    await prefs.remove('user');
  }

  static Future<Map<String, String>> _headers() async {
    final prefs = await SharedPreferences.getInstance();
    final token = prefs.getString('token') ?? '';
    return {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      if (token.isNotEmpty) 'Authorization': 'Bearer $token',
    };
  }

  static Future<Map<String, dynamic>> _handleResponse(http.Response response) async {
    Map<String, dynamic> data;
    try {
      final decoded = jsonDecode(response.body);
      if (decoded is Map<String, dynamic>) {
        data = decoded;
      } else {
        data = {'data': decoded};
      }
    } catch (_) {
      throw ApiException(
        response.statusCode,
        'Unexpected server response (HTTP ${response.statusCode})',
      );
    }

    if (response.statusCode == 401) {
      await clearSession();
      throw ApiException(401, data['message']?.toString() ?? 'Session expired. Please login again.');
    }

    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw ApiException(
        response.statusCode,
        data['message']?.toString() ?? 'Request failed (HTTP ${response.statusCode})',
      );
    }

    return data;
  }

  static Future<Map<String, dynamic>> login(String email, String password) async {
    final response = await http
        .post(
          Uri.parse('$baseUrl/auth/login'),
          headers: const {'Content-Type': 'application/json', 'Accept': 'application/json'},
          body: jsonEncode({'email': email, 'password': password}),
        )
        .timeout(_timeout);

    final data = await _handleResponse(response);
    if (data['token'] != null) {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('token', data['token'].toString());
      if (data['user'] != null) {
        await prefs.setString('user', jsonEncode(data['user']));
      }
    }
    return data;
  }

  static Future<void> logout() async {
    try {
      final headers = await _headers();
      await http.post(Uri.parse('$baseUrl/auth/logout'), headers: headers).timeout(_timeout);
    } catch (_) {
      // Always clear local session even if server is unreachable
    } finally {
      await clearSession();
    }
  }

  static Future<Map<String, dynamic>> me() async {
    final headers = await _headers();
    final response = await http.get(Uri.parse('$baseUrl/auth/me'), headers: headers).timeout(_timeout);
    return _handleResponse(response);
  }

  static Future<Map<String, dynamic>> getDashboard() async {
    final headers = await _headers();
    final response = await http.get(Uri.parse('$baseUrl/dashboard/stats'), headers: headers).timeout(_timeout);
    return _handleResponse(response);
  }

  static Future<Map<String, dynamic>> getClasses() async {
    final headers = await _headers();
    final response = await http.get(Uri.parse('$baseUrl/classes'), headers: headers).timeout(_timeout);
    return _handleResponse(response);
  }

  static Future<Map<String, dynamic>> openSession(Map<String, dynamic> body) async {
    final headers = await _headers();
    final response = await http
        .post(
          Uri.parse('$baseUrl/attendance/sessions'),
          headers: headers,
          body: jsonEncode(body),
        )
        .timeout(_timeout);
    return _handleResponse(response);
  }

  static Future<Map<String, dynamic>> scanAttendance(Map<String, dynamic> body) async {
    final headers = await _headers();
    final response = await http
        .post(
          Uri.parse('$baseUrl/attendance/scan'),
          headers: headers,
          body: jsonEncode(body),
        )
        .timeout(_timeout);
    return _handleResponse(response);
  }

  static Future<Map<String, dynamic>> getSessionList(String sessionId) async {
    final headers = await _headers();
    final response = await http
        .get(Uri.parse('$baseUrl/attendance/sessions/$sessionId/list'), headers: headers)
        .timeout(_timeout);
    return _handleResponse(response);
  }

  static Future<Map<String, dynamic>> getAbsenceRequests() async {
    final headers = await _headers();
    final response = await http.get(Uri.parse('$baseUrl/absence-requests'), headers: headers).timeout(_timeout);
    return _handleResponse(response);
  }

  static Future<Map<String, dynamic>> approveRequest(String id) async {
    final headers = await _headers();
    final response = await http
        .post(Uri.parse('$baseUrl/absence-requests/$id/approve'), headers: headers)
        .timeout(_timeout);
    return _handleResponse(response);
  }

  static Future<Map<String, dynamic>> rejectRequest(String id, String reason) async {
    final headers = await _headers();
    final response = await http
        .post(
          Uri.parse('$baseUrl/absence-requests/$id/reject'),
          headers: headers,
          body: jsonEncode({'reason': reason}),
        )
        .timeout(_timeout);
    return _handleResponse(response);
  }

  static Future<Map<String, dynamic>> studentScan(Map<String, dynamic> body) async {
    final headers = await _headers();
    final response = await http
        .post(
          Uri.parse('$baseUrl/student/scan'),
          headers: headers,
          body: jsonEncode(body),
        )
        .timeout(_timeout);
    return _handleResponse(response);
  }

  static Future<Map<String, dynamic>> getStudentAttendance() async {
    final headers = await _headers();
    final response = await http.get(Uri.parse('$baseUrl/student/attendance'), headers: headers).timeout(_timeout);
    return _handleResponse(response);
  }
}
