import 'package:dio/dio.dart';
import '../config/constants.dart';
import '../models/property.dart';
import '../models/pagination_response.dart';
import '../models/review.dart';
import 'api_service.dart';

class PropertyService {
  final ApiService _api = ApiService();

  Future<PaginationResponse<Property>> getProperties({
    Map<String, dynamic>? filters,
    int page = 1,
    int limit = 20,
  }) async {
    try {
      final params = <String, dynamic>{
        'page': page,
        'page_size': limit,
      };
      if (filters != null) params.addAll(filters);

      final response = await _api.get(
        ApiConstants.properties,
        queryParameters: params,
      );
      final data = _api.extractData(response);
      return PaginationResponse.fromJson(
        data is Map<String, dynamic> ? data : <String, dynamic>{},
        (json) => Property.fromJson(json),
      );
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<PaginationResponse<Property>> getNearbyProperties({
    required double latitude,
    required double longitude,
    double radius = 5.0,
    int page = 1,
  }) async {
    try {
      final response = await _api.get(
        ApiConstants.nearbyProperties,
        queryParameters: {
          'latitude': latitude,
          'longitude': longitude,
          'radius': radius,
          'page': page,
          'page_size': 20,
        },
      );
      final data = _api.extractData(response);
      return PaginationResponse.fromJson(
        data is Map<String, dynamic> ? data : <String, dynamic>{},
        (json) => Property.fromJson(json),
      );
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<Property> getPropertyById(String id) async {
    try {
      final response = await _api.get(ApiConstants.propertyById(id));
      final data = _api.extractData(response);
      return Property.fromJson(data is Map<String, dynamic> ? data : <String, dynamic>{});
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<List<Review>> getReviews(String propertyId) async {
    try {
      final response = await _api.get(ApiConstants.propertyReviews(propertyId));
      final data = _api.extractData(response);
      if (data is List) {
        return data.map((json) => Review.fromJson(json)).toList();
      }
      if (data is Map && data['items'] != null) {
        return (data['items'] as List).map((json) => Review.fromJson(json)).toList();
      }
      if (data is Map && data['results'] != null) {
        return (data['results'] as List).map((json) => Review.fromJson(json)).toList();
      }
      return [];
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<PaginationResponse<Property>> searchProperties({
    required String query,
    Map<String, dynamic>? filters,
    int page = 1,
  }) async {
    try {
      final params = <String, dynamic>{
        'q': query,
        'page': page,
        'page_size': 20,
      };
      if (filters != null) params.addAll(filters);

      final response = await _api.get(
        ApiConstants.searchProperties,
        queryParameters: params,
      );
      final data = _api.extractData(response);
      return PaginationResponse.fromJson(
        data is Map<String, dynamic> ? data : <String, dynamic>{},
        (json) => Property.fromJson(json),
      );
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<List<Property>> getFeaturedProperties() async {
    try {
      final response = await _api.get(ApiConstants.featuredProperties);
      final data = _api.extractData(response);
      if (data is List) {
        return data.map((json) => Property.fromJson(json)).toList();
      }
      if (data is Map && data['items'] != null) {
        return (data['items'] as List).map((json) => Property.fromJson(json)).toList();
      }
      if (data is Map && data['results'] != null) {
        return (data['results'] as List).map((json) => Property.fromJson(json)).toList();
      }
      return [];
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
    return 'Failed to load properties';
  }
}
