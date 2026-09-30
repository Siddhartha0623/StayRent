import 'dart:io';
import 'package:dio/dio.dart';
import '../config/constants.dart';
import '../models/property.dart';
import 'api_service.dart';
import '../utils/storage.dart';

class PropertyService {
  final _api = ApiService();

  Future<Map<String, dynamic>> getMyProperties({int page = 1, int limit = 20}) async {
    final user = await Storage.getUser();
    final ownerId = user?['id'] ?? 0;
    final response = await _api.get(ApiConstants.properties, queryParameters: {
      'owner_id': ownerId,
      'status': 'all',
      'page': page,
      'per_page': limit,
    });
    final data = _api.extractData(response);
    return data is Map<String, dynamic> ? data : <String, dynamic>{};
  }

  Future<Property> getPropertyById(String id) async {
    final response = await _api.get(ApiConstants.propertyById(id));
    final data = _api.extractData(response);
    return Property.fromJson(data is Map<String, dynamic>
        ? (data['property'] is Map<String, dynamic> ? data['property'] as Map<String, dynamic> : data)
        : <String, dynamic>{});
  }

  Future<Map<String, dynamic>> createProperty(Map<String, dynamic> data) async {
    final response = await _api.post(ApiConstants.createProperty, data: data);
    final unwrapped = _api.extractData(response);
    return unwrapped is Map<String, dynamic> ? unwrapped : response.data;
  }

  /// Creates a property with its photos in a single multipart request.
  ///
  /// `create.php` requires at least one photo and validates the per-category
  /// counts on the same request, so the photos cannot be uploaded afterwards.
  /// Scalar values are sent as form fields under the names the endpoint reads
  /// (`property_type_id`, `room_type_id`, `amenity_ids`, ...).
  Future<Map<String, dynamic>> createPropertyWithImages(
    Map<String, dynamic> data,
    List<File> files, {
    required List<String> categories,
  }) async {
    if (files.isEmpty) {
      throw ArgumentError('At least one property photo is required');
    }
    if (files.length != categories.length) {
      throw ArgumentError('Each property photo needs a category');
    }
    final formData = FormData();
    data.forEach((key, value) {
      if (value == null) return;
      if (value is List) {
        for (final item in value) {
          formData.fields.add(MapEntry('$key[]', '$item'));
        }
      } else {
        formData.fields.add(MapEntry(key, '$value'));
      }
    });
    for (var i = 0; i < files.length; i++) {
      formData.files.add(MapEntry(
        'images[]',
        await MultipartFile.fromFile(files[i].path),
      ));
      formData.fields.add(MapEntry('categories[]', categories[i]));
    }
    final response = await _api.upload(
      ApiConstants.createProperty,
      formData: formData,
    );
    final unwrapped = _api.extractData(response);
    return unwrapped is Map<String, dynamic> ? unwrapped : response.data;
  }

  Future<Map<String, dynamic>> updateProperty(String id, Map<String, dynamic> data) async {
    final response = await _api.post(ApiConstants.updateProperty(id), data: data);
    final unwrapped = _api.extractData(response);
    return unwrapped is Map<String, dynamic> ? unwrapped : response.data;
  }

  Future<void> deleteProperty(String id) async {
    await _api.post(ApiConstants.deleteProperty(id));
  }

  Future<List<dynamic>> uploadImages(
    String propertyId,
    List<File> files, {
    List<String>? categories,
  }) async {
    final cats = categories ??
        List<String>.filled(files.length, 'bedroom');
    final formData = FormData();
    for (var i = 0; i < files.length; i++) {
      formData.files.add(MapEntry(
        'images[]',
        await MultipartFile.fromFile(files[i].path),
      ));
      formData.fields.add(MapEntry('categories[]', cats[i]));
    }
    final response = await _api.upload(
      ApiConstants.propertyImages(propertyId),
      formData: formData,
    );
    final data = _api.extractData(response);
    if (data is Map<String, dynamic>) {
      final images = data['images'];
      return images is List ? images : <dynamic>[];
    }
    return <dynamic>[];
  }

  Future<void> deleteImage(String propertyId, String imageId) async {
    await _api.delete(ApiConstants.propertyImage(propertyId, imageId));
  }

  Future<ReminderConfig> getReminderConfig(int propertyId) async {
    final response = await _api.get(ApiConstants.reminderConfig(propertyId));
    final data = _api.extractData(response);
    return ReminderConfig.fromJson(data is Map<String, dynamic> ? data : <String, dynamic>{});
  }

  Future<ReminderConfig> saveReminderConfig(
    int propertyId, {
    required int reminderDaysBefore,
    required int graceDays,
    required bool enabled,
  }) async {
    final response = await _api.post(
      ApiConstants.saveReminderConfig,
      data: {
        'property_id': propertyId,
        'reminder_days_before': reminderDaysBefore,
        'grace_days': graceDays,
        'enabled': enabled,
      },
    );
    final data = _api.extractData(response);
    return ReminderConfig.fromJson(data is Map<String, dynamic> ? data : <String, dynamic>{});
  }
}

class ReminderConfig {
  final int propertyId;
  final int reminderDaysBefore;
  final int graceDays;
  final bool enabled;

  ReminderConfig({
    required this.propertyId,
    required this.reminderDaysBefore,
    required this.graceDays,
    required this.enabled,
  });

  factory ReminderConfig.fromJson(Map<String, dynamic> json) {
    return ReminderConfig(
      propertyId: (json['property_id'] as num?)?.toInt() ?? 0,
      reminderDaysBefore: (json['reminder_days_before'] as num?)?.toInt() ?? 3,
      graceDays: (json['grace_days'] as num?)?.toInt() ?? 5,
      enabled: json['enabled'] == true || json['enabled'] == 'true' || json['enabled'] == 1 || json['enabled'] == '1',
    );
  }
}
