import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/wallet.dart';
import '../services/wallet_service.dart';

enum WalletStatus { initial, loading, loaded, error }

class WalletState {
  final WalletStatus status;
  final WalletSummary summary;
  final List<Withdrawal> history;
  final String? error;
  final bool hasMore;

  WalletState({
    this.status = WalletStatus.initial,
    this.summary = const WalletSummary(
      balance: 0,
      totalEarned: 0,
      totalWithdrawn: 0,
      pendingAmount: 0,
    ),
    this.history = const [],
    this.error,
    this.hasMore = true,
  });

  WalletState copyWith({
    WalletStatus? status,
    WalletSummary? summary,
    List<Withdrawal>? history,
    String? error,
    bool? hasMore,
  }) {
    return WalletState(
      status: status ?? this.status,
      summary: summary ?? this.summary,
      history: history ?? this.history,
      error: error,
      hasMore: hasMore ?? this.hasMore,
    );
  }
}

class WalletNotifier extends StateNotifier<WalletState> {
  final WalletService _service;
  int _currentPage = 1;

  WalletNotifier(this._service) : super(WalletState());

  Future<void> fetchSummary() async {
    state = state.copyWith(status: WalletStatus.loading, error: null);
    try {
      final summary = await _service.getOverview();
      state = state.copyWith(
        status: WalletStatus.loaded,
        summary: summary,
      );
    } catch (e) {
      state = state.copyWith(
        status: WalletStatus.error,
        error: e.toString(),
      );
    }
  }

  Future<void> fetchHistory({bool refresh = false}) async {
    if (refresh) {
      _currentPage = 1;
      state = state.copyWith(history: [], status: WalletStatus.loading, error: null);
    }
    try {
      final history = await _service.getHistory(page: _currentPage);
      if (history.isEmpty) {
        state = state.copyWith(hasMore: false);
      } else {
        final updated = refresh ? history : [...state.history, ...history];
        state = state.copyWith(
          status: WalletStatus.loaded,
          history: updated,
          hasMore: history.length >= 20,
        );
        _currentPage++;
      }
    } catch (e) {
      state = state.copyWith(
        status: WalletStatus.error,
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

final walletProvider = StateNotifierProvider<WalletNotifier, WalletState>(
  (ref) {
    return WalletNotifier(ref.read(walletServiceProvider));
  },
);
