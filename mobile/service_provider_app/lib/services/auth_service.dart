import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../config/constants.dart';
import '../models/service_category.dart';
import '../models/user.dart';
import 'api_service.dart';
import '../utils/storage.dart';
import 'fcm_service.dart';

final authServiceProvider = Provider<AuthService>((ref) {
  return AuthService(ref.read(apiServiceProvider));
});

class AuthService {
  final ApiService _api;

  AuthService(this._api);

  Future<Map<String, dynamic>> sendOtp({required String phone}) async {
    final response = await _api.post(
      ApiConstants.sendOtp,
      data: {'phone': phone},
    );
    return _api.extractData(response) ?? {};
  }

  Future<Map<String, dynamic>> verifyOtp({
    required String phone,
    required String otp,
  }) async {
    final response = await _api.post(
      ApiConstants.verifyOtp,
      data: {'phone': phone, 'otp': otp},
    );
    return _api.extractData(response) ?? {};
  }

  Future<User> login(String email, String password) async {
    final response = await _api.post(
      ApiConstants.login,
      data: {'email': email, 'password': password},
    );
    final data = _api.extractData(response);
    await StorageService.saveToken(data['token']);
    final user = User.fromJson(data['user']);
    await StorageService.saveUser(user);
    // Bind this device's FCM token to the logged-in user (best effort).
    await FcmService.instance.registerToken();
    return user;
  }

  Future<User> signup({
    required String firstName,
    required String lastName,
    required String email,
    required String phone,
    required String password,
    required String otp,
    required int serviceCategoryId,
  }) async {
    final response = await _api.post(
      ApiConstants.register,
      data: {
        'full_name': '$firstName $lastName',
        'email': email,
        'phone': phone,
        'password': password,
        'role': 'service_provider',
        'otp': otp,
        'service_category_id': serviceCategoryId,
      },
    );
    final data = _api.extractData(response);
    await StorageService.saveToken(data['token']);
    final user = User.fromJson(data['user']);
    await StorageService.saveUser(user);
    // Bind this device's FCM token to the new provider (best effort).
    await FcmService.instance.registerToken();
    return user;
  }

  Future<List<ServiceCategory>> getServiceCategories() async {
    final response = await _api.get(ApiConstants.serviceCategories);
    final data = _api.extractData(response);
    if (data is! List) return const [];
    return data
        .map((json) => ServiceCategory.fromJson(json as Map<String, dynamic>))
        .toList();
  }

  Future<void> logout() async {
    // Remove this device's FCM token from the backend (best effort).
    await FcmService.instance.deleteToken();
    try {
      await _api.post(ApiConstants.logout);
    } catch (_) {}
    await StorageService.clearAll();
  }

  Future<void> forgotPassword(String email) async {
    await _api.post(
      ApiConstants.forgotPassword,
      data: {'email': email},
    );
  }

  Future<User?> getCurrentUser() async {
    final token = await StorageService.getToken();
    if (token == null) return null;
    try {
      final response = await _api.get(ApiConstants.me);
      final data = _api.extractData(response);

      if (data != null && data['user'] != null) {
        final user = User.fromJson(data['user']);
        await StorageService.saveUser(user);
        return user;
      }
      return null;
    } on ApiException catch (e) {
      if (e.statusCode == 401) {
        await StorageService.clearAll();
      }
      return null;
    } catch (_) {
      return await StorageService.getUser();
    }
  }
}
