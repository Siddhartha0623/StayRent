import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/owner_wallet.dart';
import '../services/wallet_service.dart';

/// Dedicated wallet state layer (requirement: keep wallet state out of other
/// services / local setState).
class WalletState {
  final WalletBalance? balance;
  final List<OwnerWalletLedgerEntry> ledger;
  final List<OwnerWithdrawal> withdrawals;
  final List<OwnerPayoutAccount> accounts;
  final bool isLoading;
  final bool accountsLoading;
  final bool ledgerLoadingMore;
  final bool withdrawalsLoadingMore;
  final bool hasMoreLedger;
  final bool hasMoreWithdrawals;
  final int ledgerPage;
  final int withdrawalsPage;
  final bool isSubmitting;
  final String? error;

  const WalletState({
    this.balance,
    this.ledger = const [],
    this.withdrawals = const [],
    this.accounts = const [],
    this.isLoading = false,
    this.accountsLoading = false,
    this.ledgerLoadingMore = false,
    this.withdrawalsLoadingMore = false,
    this.hasMoreLedger = false,
    this.hasMoreWithdrawals = false,
    this.ledgerPage = 1,
    this.withdrawalsPage = 1,
    this.isSubmitting = false,
    this.error,
  });

  WalletState copyWith({
    WalletBalance? balance,
    List<OwnerWalletLedgerEntry>? ledger,
    List<OwnerWithdrawal>? withdrawals,
    List<OwnerPayoutAccount>? accounts,
    bool? isLoading,
    bool? accountsLoading,
    bool? ledgerLoadingMore,
    bool? withdrawalsLoadingMore,
    bool? hasMoreLedger,
    bool? hasMoreWithdrawals,
    int? ledgerPage,
    int? withdrawalsPage,
    bool? isSubmitting,
    String? error,
    bool clearError = false,
  }) {
    return WalletState(
      balance: balance ?? this.balance,
      ledger: ledger ?? this.ledger,
      withdrawals: withdrawals ?? this.withdrawals,
      accounts: accounts ?? this.accounts,
      isLoading: isLoading ?? this.isLoading,
      accountsLoading: accountsLoading ?? this.accountsLoading,
      ledgerLoadingMore: ledgerLoadingMore ?? this.ledgerLoadingMore,
      withdrawalsLoadingMore:
          withdrawalsLoadingMore ?? this.withdrawalsLoadingMore,
      hasMoreLedger: hasMoreLedger ?? this.hasMoreLedger,
      hasMoreWithdrawals: hasMoreWithdrawals ?? this.hasMoreWithdrawals,
      ledgerPage: ledgerPage ?? this.ledgerPage,
      withdrawalsPage: withdrawalsPage ?? this.withdrawalsPage,
      isSubmitting: isSubmitting ?? this.isSubmitting,
      error: clearError ? null : (error ?? this.error),
    );
  }
}

class WalletNotifier extends StateNotifier<WalletState> {
  static const _pageSize = 20;

  final WalletService _service = WalletService();

  WalletNotifier() : super(const WalletState());

  Future<void> fetchBalance() async {
    state = state.copyWith(isLoading: true, clearError: true);
    try {
      final data = await _service.getBalance();
      state = state.copyWith(
        balance: WalletBalance.fromJson(data),
        isLoading: false,
      );
    } catch (e) {
      state = state.copyWith(isLoading: false, error: e.toString());
    }
  }

  Future<void> fetchLedger({bool refresh = false}) async {
    final page = refresh ? 1 : state.ledgerPage + 1;
    if (!refresh && (state.ledgerLoadingMore || !state.hasMoreLedger)) return;
    state = state.copyWith(
      isLoading: refresh ? true : state.isLoading,
      ledgerLoadingMore: !refresh,
      clearError: true,
    );
    try {
      final data = await _service.getLedger(page: page, perPage: _pageSize);
      final items = _service.parseLedger(data);
      final totalPages = _service.totalPages(data) ?? (page >= 1 ? page : 1);
      state = state.copyWith(
        ledger: refresh ? items : [...state.ledger, ...items],
        ledgerLoadingMore: false,
        isLoading: false,
        hasMoreLedger: page < totalPages,
        ledgerPage: page,
      );
    } catch (e) {
      state = state.copyWith(
        ledgerLoadingMore: false,
        isLoading: false,
        error: e.toString(),
      );
    }
  }

  Future<void> fetchWithdrawals({bool refresh = false}) async {
    final page = refresh ? 1 : state.withdrawalsPage + 1;
    if (!refresh &&
        (state.withdrawalsLoadingMore || !state.hasMoreWithdrawals)) {
      return;
    }
    state = state.copyWith(
      isLoading: refresh ? true : state.isLoading,
      withdrawalsLoadingMore: !refresh,
      clearError: true,
    );
    try {
      final data = await _service.getWithdrawals(page: page, perPage: _pageSize);
      final items = _service.parseWithdrawals(data);
      final totalPages = _service.totalPages(data) ?? (page >= 1 ? page : 1);
      state = state.copyWith(
        withdrawals: refresh ? items : [...state.withdrawals, ...items],
        withdrawalsLoadingMore: false,
        isLoading: false,
        hasMoreWithdrawals: page < totalPages,
        withdrawalsPage: page,
      );
    } catch (e) {
      state = state.copyWith(
        withdrawalsLoadingMore: false,
        isLoading: false,
        error: e.toString(),
      );
    }
  }

  Future<void> fetchAccounts() async {
    state = state.copyWith(
      accountsLoading: true,
      clearError: true,
    );
    try {
      final data = await _service.getPayoutAccounts();
      state = state.copyWith(
        accounts: _service.parseAccounts(data),
        accountsLoading: false,
      );
    } catch (e) {
      state = state.copyWith(accountsLoading: false, error: e.toString());
    }
  }

  Future<void> loadMoreLedger() => fetchLedger(refresh: false);

  Future<void> loadMoreWithdrawals() => fetchWithdrawals(refresh: false);

  Future<void> refreshAll() async {
    await Future.wait([
      fetchBalance(),
      fetchLedger(refresh: true),
      fetchWithdrawals(refresh: true),
      fetchAccounts(),
    ]);
  }

  /// Submits a withdrawal request. Returns the new withdrawal id. Errors are
  /// rethrown for the caller to surface (e.g. 403 unverified, 422 validation,
  /// 429 rate limit). Sets [WalletState.isSubmitting] synchronously so the UI
  /// can disable the confirm button before the first frame awaits.
  Future<int> requestWithdrawal({
    required double amount,
    int? payoutAccountId,
  }) async {
    state = state.copyWith(isSubmitting: true, clearError: true);
    try {
      final data = await _service.requestWithdrawal(
        amount: amount,
        payoutAccountId: payoutAccountId,
      );
      state = state.copyWith(isSubmitting: false);
      await refreshAll();
      return (data['id'] ?? 0) is num
          ? (data['id'] as num).toInt()
          : int.tryParse('${data['id']}') ?? 0;
    } catch (e) {
      state = state.copyWith(isSubmitting: false);
      rethrow;
    }
  }

  Future<void> cancelWithdrawal(int id) async {
    if (state.isSubmitting) return;
    state = state.copyWith(isSubmitting: true, clearError: true);
    try {
      await _service.cancelWithdrawal(id);
      state = state.copyWith(isSubmitting: false);
      await refreshAll();
    } catch (e) {
      state = state.copyWith(isSubmitting: false);
      rethrow;
    }
  }

  Future<int> addPayoutAccount(Map<String, dynamic> payload) async {
    if (state.isSubmitting) return 0;
    state = state.copyWith(isSubmitting: true, clearError: true);
    try {
      final data = await _service.addPayoutAccount(payload);
      state = state.copyWith(isSubmitting: false);
      await fetchAccounts();
      final id = (data['id'] ?? 0) is num
          ? (data['id'] as num).toInt()
          : int.tryParse('${data['id']}') ?? 0;
      return id;
    } catch (e) {
      state = state.copyWith(isSubmitting: false);
      rethrow;
    }
  }

  Future<void> setDefaultPayoutAccount(int id) async {
    if (state.isSubmitting) return;
    state = state.copyWith(isSubmitting: true, clearError: true);
    try {
      await _service.setDefaultPayoutAccount(id);
      state = state.copyWith(isSubmitting: false);
      await fetchAccounts();
    } catch (e) {
      state = state.copyWith(isSubmitting: false);
      rethrow;
    }
  }

  Future<void> removePayoutAccount(int id) async {
    if (state.isSubmitting) return;
    state = state.copyWith(isSubmitting: true, clearError: true);
    try {
      await _service.removePayoutAccount(id);
      state = state.copyWith(isSubmitting: false);
      await fetchAccounts();
    } catch (e) {
      state = state.copyWith(isSubmitting: false);
      rethrow;
    }
  }
}

final walletProvider =
    StateNotifierProvider<WalletNotifier, WalletState>((ref) {
  return WalletNotifier();
});