import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/service_review.dart';
import '../services/review_service.dart';

enum ReviewStatus { initial, loading, loaded, error }

class ReviewState {
  final ReviewStatus status;
  final List<ServiceReview> reviews;
  final String? error;
  final bool hasMore;
  final double averageRating;

  ReviewState({
    this.status = ReviewStatus.initial,
    this.reviews = const [],
    this.error,
    this.hasMore = true,
    this.averageRating = 0.0,
  });

  ReviewState copyWith({
    ReviewStatus? status,
    List<ServiceReview>? reviews,
    String? error,
    bool? hasMore,
    double? averageRating,
  }) {
    return ReviewState(
      status: status ?? this.status,
      reviews: reviews ?? this.reviews,
      error: error,
      hasMore: hasMore ?? this.hasMore,
      averageRating: averageRating ?? this.averageRating,
    );
  }
}

class ReviewNotifier extends StateNotifier<ReviewState> {
  final ReviewService _service;
  int _currentPage = 1;

  ReviewNotifier(this._service) : super(ReviewState());

  Future<void> fetchReviews({bool refresh = false}) async {
    if (refresh) {
      _currentPage = 1;
      state = state.copyWith(reviews: [], status: ReviewStatus.loading, error: null);
    }
    try {
      final reviews = await _service.getMyReviews(page: _currentPage);
      if (reviews.isEmpty) {
        state = state.copyWith(hasMore: false, status: ReviewStatus.loaded);
      } else {
        final updated = refresh ? reviews : [...state.reviews, ...reviews];
        double avg = 0.0;
        if (updated.isNotEmpty) {
          avg = updated.map((r) => r.rating).reduce((a, b) => a + b) /
              updated.length;
        }
        state = state.copyWith(
          status: ReviewStatus.loaded,
          reviews: updated,
          averageRating: avg,
          hasMore: reviews.length >= 20,
        );
        _currentPage++;
      }
    } catch (e) {
      state = state.copyWith(
        status: ReviewStatus.error,
        error: e.toString(),
      );
    }
  }

  void clearError() {
    state = state.copyWith(error: null);
  }
}

final reviewProvider = StateNotifierProvider<ReviewNotifier, ReviewState>(
  (ref) {
    return ReviewNotifier(ref.read(reviewServiceProvider));
  },
);
