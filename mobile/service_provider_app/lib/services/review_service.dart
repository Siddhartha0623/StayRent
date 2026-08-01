import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../config/constants.dart';
import '../models/service_review.dart';
import 'api_service.dart';

final reviewServiceProvider = Provider<ReviewService>((ref) {
  return ReviewService(ref.read(apiServiceProvider));
});

class ReviewService {
  final ApiService _api;

  ReviewService(this._api);

  Future<List<ServiceReview>> getMyReviews({int page = 1}) async {
    final response = await _api.get(
      ApiConstants.reviews,
      queryParameters: {'page': page},
    );
    final data = response.data;
    final results = data is Map<String, dynamic> ? data['results'] ?? [] : data;
    return (results as List)
        .map((json) => ServiceReview.fromJson(json))
        .toList();
  }
}
