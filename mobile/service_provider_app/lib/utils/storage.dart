import 'dart:convert';
import 'package:shared_preferences/shared_preferences.dart';
import '../config/constants.dart';
import '../models/user.dart';

class StorageService {
  static SharedPreferences? _prefs;

  static Future<SharedPreferences> get prefs async {
    _prefs ??= await SharedPreferences.getInstance();
    return _prefs!;
  }

  static Future<void> saveToken(String token) async {
    final p = await prefs;
    await p.setString(AppConstants.tokenKey, token);
  }

  static Future<String?> getToken() async {
    final p = await prefs;
    return p.getString(AppConstants.tokenKey);
  }

  static Future<void> saveRefreshToken(String token) async {
    final p = await prefs;
    await p.setString(AppConstants.refreshTokenKey, token);
  }

  static Future<String?> getRefreshToken() async {
    final p = await prefs;
    return p.getString(AppConstants.refreshTokenKey);
  }

  static Future<void> saveUser(User user) async {
    final p = await prefs;
    await p.setString(AppConstants.userKey, jsonEncode(user.toJson()));
  }

  static Future<User?> getUser() async {
    final p = await prefs;
    final userJson = p.getString(AppConstants.userKey);
    if (userJson == null) return null;
    try {
      return User.fromJson(jsonDecode(userJson));
    } catch (_) {
      return null;
    }
  }

  static Future<void> clearAll() async {
    final p = await prefs;
    await p.remove(AppConstants.tokenKey);
    await p.remove(AppConstants.refreshTokenKey);
    await p.remove(AppConstants.userKey);
  }

  static Future<bool> hasToken() async {
    final token = await getToken();
    return token != null && token.isNotEmpty;
  }
}
