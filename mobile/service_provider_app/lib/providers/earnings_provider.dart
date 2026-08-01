import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/earnings_summary.dart';
import '../services/earnings_service.dart';

enum EarningsStatus { initial, loading, loaded, error }

class EarningsState {
  final EarningsStatus status;
  final EarningsSummary summary;
  final List<EarningsEntry> history;
  final String? error;
  final bool hasMore;

  EarningsState({
    this.status = EarningsStatus.initial,
    this.summary = const EarningsSummary(
      totalEarnings: 0,
      thisMonth: 0,
      thisWeek: 0,
      pendingPayout: 0,
      completedServices: 0,
    ),
    this.history = const [],
    this.error,
    this.hasMore = true,
  });

  EarningsState copyWith({
    EarningsStatus? status,
    EarningsSummary? summary,
    List<EarningsEntry>? history,
    String? error,
    bool? hasMore,
  }) {
    return EarningsState(
      status: status ?? this.status,
      summary: summary ?? this.summary,
      history: history ?? this.history,
      error: error,
      hasMore: hasMore ?? this.hasMore,
    );
  }
}

class EarningsNotifier extends StateNotifier<EarningsState> {
  final EarningsService _service;
  int _currentPage = 1;

  EarningsNotifier(this._service) : super(EarningsState());

  Future<void> fetchSummary() async {
    state = state.copyWith(status: EarningsStatus.loading, error: null);
    try {
      final summary = await _service.getEarningsSummary();
      state = state.copyWith(
        status: EarningsStatus.loaded,
        summary: summary,
      );
    } catch (e) {
      state = state.copyWith(
        status: EarningsStatus.error,
        error: e.toString(),
      );
    }
  }

  Future<void> fetchHistory({bool refresh = false}) async {
    if (refresh) {
      _currentPage = 1;
      state = state.copyWith(history: [], status: EarningsStatus.loading, error: null);
    }
    try {
      final history = await _service.getEarningsHistory(page: _currentPage);
      if (history.isEmpty) {
        state = state.copyWith(hasMore: false);
      } else {
        final updated = refresh ? history : [...state.history, ...history];
        state = state.copyWith(
          status: EarningsStatus.loaded,
          history: updated,
          hasMore: history.length >= 20,
        );
        _currentPage++;
      }
    } catch (e) {
      state = state.copyWith(
        status: EarningsStatus.error,
        error: e.toString(),
      );
    }
  }

  Future<void> refreshAll() async {
    await Future.wait([fetchSummary(), fetchHistory(refresh: true)]);
  }

  void clearError() {
    state = state.copyWith(error: null);
  }
}

final earningsProvider = StateNotifierProvider<EarningsNotifier, EarningsState>(
  (ref) {
    return EarningsNotifier(ref.read(earningsServiceProvider));
  },
);
