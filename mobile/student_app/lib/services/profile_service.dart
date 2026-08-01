import 'dart:io';
import 'package:dio/dio.dart';
import '../config/constants.dart';
import '../models/user.dart';
import '../utils/storage.dart';
import 'api_service.dart';

class ProfileService {
  final ApiService _api = ApiService();

  Future<User> updateProfile({
    required String fullName,
    required String phone,
  }) async {
    final response = await _api.put(
      ApiConstants.updateProfile,
      data: {
        'full_name': fullName,
        'phone': phone,
      },
    );
    final data = _api.extractData(response);
    final user = User.fromJson(data['user'] ?? data);
    await StorageService.saveUser(user);
    return user;
  }

  Future<User> uploadProfilePhoto(File imageFile) async {
    final formData = FormData.fromMap({
      'file': await MultipartFile.fromFile(
        imageFile.path,
        filename: 'profile_photo.jpg',
      ),
    });
    final response = await _api.upload(ApiConstants.profilePhoto, formData);
    final data = _api.extractData(response);
    final user = User.fromJson(data['user'] ?? data);
    await StorageService.saveUser(user);
    return user;
  }

  Future<void> changePassword({
    required String currentPassword,
    required String newPassword,
  }) async {
    await _api.post(
      ApiConstants.changePassword,
      data: {
        'current_password': currentPassword,
        'new_password': newPassword,
      },
    );
  }
}
