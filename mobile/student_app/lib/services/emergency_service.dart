import 'package:dio/dio.dart';
import '../config/constants.dart';
import '../models/emergency_contact.dart';
import 'api_service.dart';

class EmergencyService {
  final ApiService _api = ApiService();

  Future<void> sendAlert({
    required double latitude,
    required double longitude,
    String? message,
  }) async {
    try {
      await _api.post(
        ApiConstants.emergencyAlert,
        data: {
          'latitude': latitude,
          'longitude': longitude,
          if (message != null) 'message': message,
        },
      );
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<List<EmergencyContact>> getContacts() async {
    try {
      final response = await _api.get(ApiConstants.emergencyContacts);
      final data = _api.extractData(response);
      if (data is List) {
        return data.map((json) => EmergencyContact.fromJson(json)).toList();
      }
      if (data is Map && data['items'] != null) {
        return (data['items'] as List).map((json) => EmergencyContact.fromJson(json)).toList();
      }
      if (data is Map && data['results'] != null) {
        return (data['results'] as List).map((json) => EmergencyContact.fromJson(json)).toList();
      }
      return [];
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<EmergencyContact> addContact({
    required String name,
    required String phone,
    required String relationship,
  }) async {
    try {
      final response = await _api.post(
        ApiConstants.emergencyContacts,
        data: {
          'name': name,
          'phone': phone,
          'relationship': relationship,
        },
      );
      final data = _api.extractData(response);
      final Map<String, dynamic> contactJson = data is Map<String, dynamic>
          ? Map<String, dynamic>.from(data)
          : <String, dynamic>{};
      contactJson['name'] = contactJson['name'] ?? name;
      contactJson['phone'] = contactJson['phone'] ?? phone;
      contactJson['relationship'] = contactJson['relationship'] ?? relationship;
      return EmergencyContact.fromJson(contactJson);
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<void> deleteContact(String id) async {
    try {
      await _api.delete(ApiConstants.emergencyContactById(id));
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  String _handleError(DioException e) {
    if (e.response != null && e.response?.data != null) {
      final data = e.response!.data;
      if (data is Map<String, dynamic>) {
        return data['detail'] ?? data['message'] ?? 'An error occurred';
      }
    }
    return 'An error occurred';
  }
}
