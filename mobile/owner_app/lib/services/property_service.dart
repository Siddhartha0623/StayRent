import 'dart:io';
import 'package:dio/dio.dart';
import '../config/constants.dart';
import '../models/property.dart';
import 'api_service.dart';

class PropertyService {
  final _api = ApiService();

  Future<Map<String, dynamic>> getMyProperties({int page = 1, int limit = 20}) async {
    final response = await _api.get(ApiConstants.properties, queryParameters: {
      'owner': 'me',
      'page': page,
      'limit': limit,
    });
    return response.data;
  }

  Future<Property> getPropertyById(String id) async {
    final response = await _api.get(ApiConstants.propertyById(id));
    return Property.fromJson(response.data['property'] ?? response.data);
  }

  Future<Map<String, dynamic>> createProperty(Map<String, dynamic> data) async {
    final response = await _api.post(ApiConstants.createProperty, data: data);
    return response.data;
  }

  Future<Map<String, dynamic>> updateProperty(String id, Map<String, dynamic> data) async {
    final response = await _api.post(ApiConstants.updateProperty, data: {...data, 'id': id});
    return response.data;
  }

  Future<void> deleteProperty(String id) async {
    await _api.post(ApiConstants.deleteProperty, data: {'id': id});
  }

  Future<List<dynamic>> uploadImages(String propertyId, List<File> files) async {
    final formData = FormData();
    for (var file in files) {
      formData.files.add(MapEntry(
        'images[]',
        await MultipartFile.fromFile(file.path),
      ));
    }
    final response = await _api.upload(
      ApiConstants.propertyImages(propertyId),
      formData: formData,
    );
    return response.data['images'] ?? [];
  }

  Future<void> deleteImage(String propertyId, String imageId) async {
    await _api.delete(ApiConstants.propertyImage(propertyId, imageId));
  }
}
