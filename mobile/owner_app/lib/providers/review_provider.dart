import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/review.dart';
import '../services/review_service.dart';

class ReviewState {
  final List<Review> reviews;
  final bool loading;
  final String? error;

  ReviewState({this.reviews = const [], this.loading = false, this.error});

  ReviewState copyWith({List<Review>? reviews, bool? loading, String? error}) {
    return ReviewState(
      reviews: reviews ?? this.reviews,
      loading: loading ?? this.loading,
      error: error,
    );
  }
}

class ReviewNotifier extends StateNotifier<ReviewState> {
  final _service = ReviewService();

  ReviewNotifier() : super(ReviewState());

  Future<void> fetchReviews() async {
    state = state.copyWith(loading: true);
    try {
      final data = await _service.getMyPropertyReviews();
      final reviews = _service.parseReviews(data['reviews'] ?? data);
      state = state.copyWith(reviews: reviews, loading: false);
    } catch (e) {
      state = state.copyWith(loading: false, error: e.toString());
    }
  }

  Future<bool> replyToReview(String reviewId, String reply) async {
    try {
      await _service.replyToReview(reviewId, reply);
      state = state.copyWith(
        reviews: state.reviews.map((r) =>
          r.id.toString() == reviewId
              ? Review(
                  id: r.id, propertyId: r.propertyId, propertyName: r.propertyName,
                  studentId: r.studentId, studentName: r.studentName,
                  studentPhoto: r.studentPhoto, rating: r.rating,
                  comment: r.comment, ownerReply: reply,
                  repliedAt: DateTime.now().toIso8601String(),
                  createdAt: r.createdAt,
                )
              : r
        ).toList(),
      );
      return true;
    } catch (e) {
      return false;
    }
  }
}

final reviewProvider = StateNotifierProvider<ReviewNotifier, ReviewState>((ref) {
  return ReviewNotifier();
});
