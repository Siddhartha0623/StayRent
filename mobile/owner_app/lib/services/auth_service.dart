import '../config/constants.dart';
import '../models/user.dart';
import '../utils/storage.dart';
import 'api_service.dart';
import 'fcm_service.dart';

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
    required String aadhaarNumber,
  }) async {
    final response = await _api.post(ApiConstants.register, data: {
      'full_name': fullName,
      'email': email,
      'phone': phone,
      'password': password,
      'role': 'owner',
      'otp': otp,
      'aadhaar_number': aadhaarNumber,
    });

    final data = _api.extractData(response);
    if (data != null && data['token'] != null) {
      await Storage.saveToken(data['token']);
      if (data['user'] != null) {
        await Storage.saveUser(User.fromJson(data['user']).toJson());
      }
    }
    // Bind this device's FCM token to the new user (best effort).
    await FcmService.instance.registerToken();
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
      await Storage.saveToken(data['token']);
      if (data['user'] != null) {
        await Storage.saveUser(User.fromJson(data['user']).toJson());
      }
    }
    // Bind this device's FCM token to the logged-in user (best effort).
    await FcmService.instance.registerToken();
    return data ?? {};
  }

  Future<void> logout() async {
    // Unregister the FCM device token before revoking the JWT.
    await FcmService.instance.deleteToken();
    try {
      await _api.post(ApiConstants.logout);
    } catch (_) {}
    await Storage.clearAll();
  }

  Future<void> forgotPassword(String email) async {
    await _api.post(ApiConstants.forgotPassword, data: {'email': email});
  }

  Future<User?> getCurrentUser() async {
    try {
      final token = await Storage.getToken();
      if (token == null) return null;

      final response = await _api.get(ApiConstants.me);
      final data = _api.extractData(response);

      if (data != null && data['user'] != null) {
        final user = User.fromJson(data['user']);
        await Storage.saveUser(user.toJson());
        return user;
      }
      return null;
    } on ApiException catch (e) {
      if (e.statusCode == 401) {
        await Storage.clearAll();
      }
      return null;
    }
  }

  Future<String?> getToken() async {
    return await Storage.getToken();
  }

  Future<User?> getStoredUser() async {
    final data = await Storage.getUser();
    if (data != null) {
      return User.fromJson(data);
    }
    return null;
  }

  Future<bool> isLoggedIn() async {
    final token = await Storage.getToken();
    return token != null && token.isNotEmpty;
  }
}
