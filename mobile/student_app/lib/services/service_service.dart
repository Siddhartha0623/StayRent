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
      final data = response.data;
      if (data is List) {
        return data.map((json) => ServiceCategory.fromJson(json)).toList();
      }
      if (data['results'] != null) {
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
  }) async {
    try {
      final params = <String, dynamic>{};
      if (latitude != null) params['latitude'] = latitude;
      if (longitude != null) params['longitude'] = longitude;

      final response = await _api.get(
        ApiConstants.serviceProviders(categoryId),
        queryParameters: params,
      );
      final data = response.data;
      if (data is List) {
        return data.map((json) => ServiceProviderModel.fromJson(json)).toList();
      }
      if (data['results'] != null) {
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
      return ServiceProviderModel.fromJson(response.data);
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<ServiceRequest> createServiceRequest({
    required String providerId,
    required String description,
    required DateTime serviceDate,
    String? serviceTime,
    String? notes,
  }) async {
    try {
      final response = await _api.post(
        ApiConstants.createServiceRequest,
        data: {
          'provider_id': providerId,
          'description': description,
          'service_date': serviceDate.toIso8601String().split('T')[0],
          if (serviceTime != null) 'service_time': serviceTime,
          if (notes != null) 'notes': notes,
        },
      );
      return ServiceRequest.fromJson(response.data);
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
      final data = response.data;
      if (data is List) {
        return data.map((json) => ServiceRequest.fromJson(json)).toList();
      }
      if (data['results'] != null) {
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
