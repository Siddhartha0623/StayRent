import '../config/constants.dart';
import '../models/review.dart';
import 'api_service.dart';

class ReviewService {
  final _api = ApiService();

  Future<Map<String, dynamic>> getMyPropertyReviews({int page = 1}) async {
    final response = await _api.get(ApiConstants.reviews, queryParameters: {'page': page});
    return response.data;
  }

  Future<Map<String, dynamic>> replyToReview(String reviewId, String reply) async {
    final response = await _api.post(
      ApiConstants.replyReview,
      data: {'id': reviewId, 'reply': reply},
    );
    return response.data;
  }

  List<Review> parseReviews(dynamic data) {
    if (data is List) return data.map((e) => Review.fromJson(e)).toList();
    if (data is Map && data['reviews'] != null) {
      return (data['reviews'] as List).map((e) => Review.fromJson(e)).toList();
    }
    return [];
  }
}
