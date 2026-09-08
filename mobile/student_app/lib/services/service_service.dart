import 'package:dio/dio.dart';
import '../config/constants.dart';
import '../models/service_category.dart';
import '../models/service_provider.dart';
import '../models/service_request.dart';
import '../models/review.dart';
import 'api_service.dart';

class ServiceService {
  final ApiService _api = ApiService();

  Future<List<ServiceCategory>> getCategories() async {
    try {
      final response = await _api.get(ApiConstants.serviceCategories);
      final data = _api.extractData(response);
      if (data is List) {
        return data.map((json) => ServiceCategory.fromJson(json)).toList();
      }
      if (data is Map && data['items'] is List) {
        return (data['items'] as List).map((json) => ServiceCategory.fromJson(json)).toList();
      }
      if (data is Map && data['results'] is List) {
        return (data['results'] as List).map((json) => ServiceCategory.fromJson(json)).toList();
      }
      return [];
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<List<ServiceProviderModel>> getProviders(
    String categoryId, {
    double? latitude,
    double? longitude,
    double radius = 50,
  }) async {
    try {
      final params = <String, dynamic>{
        if (latitude != null) 'latitude': latitude,
        if (longitude != null) 'longitude': longitude,
        'radius': radius,
      };
      if (categoryId.isNotEmpty) params['category_id'] = categoryId;

      final response = await _api.get(
        ApiConstants.serviceProviders(categoryId),
        queryParameters: params,
      );
      final data = _api.extractData(response);
      if (data is List) {
        return data.map((json) => ServiceProviderModel.fromJson(json)).toList();
      }
      if (data is Map && data['items'] is List) {
        return (data['items'] as List).map((json) => ServiceProviderModel.fromJson(json)).toList();
      }
      if (data is Map && data['results'] is List) {
        return (data['results'] as List).map((json) => ServiceProviderModel.fromJson(json)).toList();
      }
      return [];
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<ServiceProviderModel> getProviderById(String id) async {
    try {
      final response = await _api.get(ApiConstants.serviceProviderById(id));
      final data = _api.extractData(response);
      return ServiceProviderModel.fromJson(data is Map<String, dynamic> ? data : <String, dynamic>{});
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<ServiceRequest> createServiceRequest({
    required String categoryId,
    required String title,
    required String description,
    required String address,
    DateTime? serviceDate,
    String? serviceTime,
    double? latitude,
    double? longitude,
    String? providerId,
  }) async {
    try {
      final response = await _api.post(
        ApiConstants.createServiceRequest,
        data: {
          'category_id': int.tryParse(categoryId) ?? categoryId,
          'title': title,
          'description': description,
          'address': address,
          if (serviceDate != null)
            'scheduled_date': serviceDate.toIso8601String().split('T')[0],
          if (serviceTime != null) 'scheduled_time': serviceTime,
          if (latitude != null) 'latitude': latitude,
          if (longitude != null) 'longitude': longitude,
          if (providerId != null && providerId.isNotEmpty)
            'provider_id': int.tryParse(providerId) ?? providerId,
        },
      );
      final data = _api.extractData(response);
      return ServiceRequest.fromJson(data is Map<String, dynamic> ? data : <String, dynamic>{});
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<List<ServiceRequest>> getServiceRequests({String? status}) async {
    try {
      final params = <String, dynamic>{};
      if (status != null) params['status'] = status;

      final response = await _api.get(
        ApiConstants.serviceRequests,
        queryParameters: params,
      );
      final data = _api.extractData(response);
      if (data is List) {
        return data.map((json) => ServiceRequest.fromJson(json)).toList();
      }
      if (data is Map && data['items'] is List) {
        return (data['items'] as List).map((json) => ServiceRequest.fromJson(json)).toList();
      }
      if (data is Map && data['results'] is List) {
        return (data['results'] as List).map((json) => ServiceRequest.fromJson(json)).toList();
      }
      return [];
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<void> cancelServiceRequest(String id) async {
    try {
      await _api.post(
        ApiConstants.cancelServiceRequest,
        data: {'id': id},
      );
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<Review> submitReview({
    required String providerId,
    required double rating,
    String? comment,
  }) async {
    try {
      final response = await _api.post(
        ApiConstants.serviceReview,
        data: {
          'provider_id': providerId,
          'rating': rating,
          if (comment != null) 'comment': comment,
        },
      );
      return Review.fromJson(response.data);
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
