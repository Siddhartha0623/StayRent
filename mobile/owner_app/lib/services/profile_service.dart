import 'dart:io';
import 'package:dio/dio.dart';
import '../config/constants.dart';
import 'api_service.dart';

class ProfileService {
  final _api = ApiService();

  Future<Map<String, dynamic>> updateProfile({
    required String fullName,
    required String phone,
  }) async {
    final response = await _api.put(
      ApiConstants.updateProfile,
      data: {'full_name': fullName, 'phone': phone},
    );
    return response.data;
  }

  Future<Map<String, dynamic>> uploadPhoto(File file) async {
    final formData = FormData.fromMap({
      'file': await MultipartFile.fromFile(file.path),
    });
    final response = await _api.upload(
      ApiConstants.profilePhoto,
      formData: formData,
    );
    return response.data;
  }

  Future<Map<String, dynamic>> changePassword({
    required String currentPassword,
    required String newPassword,
  }) async {
    final response = await _api.post(
      ApiConstants.changePassword,
      data: {
        'current_password': currentPassword,
        'new_password': newPassword,
      },
    );
    return response.data;
  }
}
