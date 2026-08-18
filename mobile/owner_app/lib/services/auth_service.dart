import 'dart:convert';
import 'package:shared_preferences/shared_preferences.dart';
import '../config/constants.dart';
import '../models/user.dart';
import 'api_service.dart';

class AuthService {
  final _api = ApiService();

  Future<Map<String, dynamic>> sendOtp({required String phone}) async {
    final response = await _api.post(ApiConstants.sendOtp, data: {
      'phone': phone,
    });
    return _api.extractData(response) ?? {};
  }

  Future<Map<String, dynamic>> verifyOtp({
    required String phone,
    required String otp,
  }) async {
    final response = await _api.post(ApiConstants.verifyOtp, data: {
      'phone': phone,
      'otp': otp,
    });
    return _api.extractData(response) ?? {};
  }

  Future<Map<String, dynamic>> signup({
    required String fullName,
    required String email,
    required String phone,
    required String password,
    required String otp,
  }) async {
    final response = await _api.post(ApiConstants.register, data: {
      'full_name': fullName,
      'email': email,
      'phone': phone,
      'password': password,
      'role': 'owner',
      'otp': otp,
    });

    final data = _api.extractData(response);
    if (data != null && data['token'] != null) {
      await _saveToken(data['token']);
      if (data['user'] != null) {
        await _saveUser(User.fromJson(data['user']));
      }
    }
    return data ?? {};
  }

  Future<Map<String, dynamic>> login({
    required String email,
    required String password,
  }) async {
    final response = await _api.post(ApiConstants.login, data: {
      'email': email,
      'password': password,
    });

    final data = _api.extractData(response);
    if (data != null && data['token'] != null) {
      await _saveToken(data['token']);
      if (data['user'] != null) {
        await _saveUser(User.fromJson(data['user']));
      }
    }
    return data ?? {};
  }

  Future<void> logout() async {
    try {
      await _api.post(ApiConstants.logout);
    } catch (_) {}
    await _clearAuth();
  }

  Future<void> forgotPassword(String email) async {
    await _api.post(ApiConstants.forgotPassword, data: {'email': email});
  }

  Future<User?> getCurrentUser() async {
    try {
      final token = await getToken();
      if (token == null) return null;

      final response = await _api.get(ApiConstants.me);
      final data = _api.extractData(response);

      if (data != null && data['user'] != null) {
        final user = User.fromJson(data['user']);
        await _saveUser(user);
        return user;
      }
      return null;
    } on ApiException catch (e) {
      if (e.statusCode == 401) {
        await _clearAuth();
      }
      return null;
    }
  }

  Future<void> _saveToken(String token) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('auth_token', token);
  }

  Future<void> _saveUser(User user) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('user_data', jsonEncode(user.toJson()));
  }

  Future<void> _clearAuth() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('auth_token');
    await prefs.remove('user_data');
  }

  Future<String?> getToken() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getString('auth_token');
  }

  Future<User?> getStoredUser() async {
    final prefs = await SharedPreferences.getInstance();
    final data = prefs.getString('user_data');
    if (data != null) {
      return User.fromJson(jsonDecode(data));
    }
    return null;
  }

  Future<bool> isLoggedIn() async {
    final token = await getToken();
    return token != null && token.isNotEmpty;
  }
}
