import 'dart:convert';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import '../models/user.dart';

class StorageService {
  static const String _tokenKey = 'auth_token';
  static const String _userKey = 'user_data';
  static const String _themeKey = 'theme_mode';
  static const String _onboardingKey = 'onboarding_done';

  static final _storage = const FlutterSecureStorage();

  static Future<void> saveToken(String token) async {
    await _storage.write(key: _tokenKey, value: token);
  }

  static Future<String?> getToken() async {
    return await _storage.read(key: _tokenKey);
  }

  static Future<void> clearToken() async {
    await _storage.delete(key: _tokenKey);
  }

  static Future<void> saveUser(User user) async {
    final jsonStr = jsonEncode(user.toJson());
    await _storage.write(key: _userKey, value: jsonStr);
  }

  static Future<User?> getUser() async {
    final jsonStr = await _storage.read(key: _userKey);
    if (jsonStr == null) return null;
    try {
      final map = jsonDecode(jsonStr) as Map<String, dynamic>;
      return User.fromJson(map);
    } catch (_) {
      return null;
    }
  }

  static Future<void> clearUser() async {
    await _storage.delete(key: _userKey);
  }

  static Future<void> saveThemeMode(String mode) async {
    await _storage.write(key: _themeKey, value: mode);
  }

  static Future<String> getThemeMode() async {
    return await _storage.read(key: _themeKey) ?? 'system';
  }

  static Future<void> setOnboardingDone() async {
    await _storage.write(key: _onboardingKey, value: 'true');
  }

  static Future<bool> isOnboardingDone() async {
    return (await _storage.read(key: _onboardingKey)) == 'true';
  }

  static Future<void> clearAll() async {
    await _storage.deleteAll();
  }
}
