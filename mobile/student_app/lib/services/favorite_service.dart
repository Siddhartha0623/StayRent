import 'package:dio/dio.dart';
import '../config/constants.dart';
import '../models/favorite.dart';
import 'api_service.dart';

class FavoriteService {
  final ApiService _api = ApiService();

  Future<void> addFavorite(String propertyId) async {
    try {
      await _api.post(
        ApiConstants.toggleFavorite,
        data: {'property_id': propertyId},
      );
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<void> removeFavorite(String propertyId) async {
    try {
      await _api.post(
        ApiConstants.toggleFavorite,
        data: {'property_id': propertyId},
      );
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<List<Favorite>> getFavorites() async {
    try {
      final response = await _api.get(ApiConstants.favorites);
      final data = response.data;
      if (data is List) {
        return data.map((json) => Favorite.fromJson(json)).toList();
      }
      if (data['results'] != null) {
        return (data['results'] as List).map((json) => Favorite.fromJson(json)).toList();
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
    return 'An error occurred';
  }
}
