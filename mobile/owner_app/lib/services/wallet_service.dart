import '../config/constants.dart';
import '../models/owner_wallet.dart';
import 'api_service.dart';

/// Owner-facing wallet & withdrawal service. All calls hit the owner-wallet
/// endpoints and throw [ApiException] on failure.
class WalletService {
  final _api = ApiService();

  /// `GET /owner-wallet/balance.php` — wallet summary.
  Future<Map<String, dynamic>> getBalance() async {
    final response = await _api.get(ApiConstants.walletBalance);
    final data = _api.extractData(response);
    return data is Map<String, dynamic> ? data : <String, dynamic>{};
  }

  /// `GET /owner-wallet/ledger.php` — paginated transaction history.
  Future<Map<String, dynamic>> getLedger({
    int page = 1,
    int perPage = 20,
    String? kind,
    String? source,
  }) async {
    final query = <String, dynamic>{
      'page': page,
      'per_page': perPage,
      if (kind != null) 'kind': kind,
      if (source != null) 'source': source,
    };
    final response = await _api.get(ApiConstants.walletLedger, queryParameters: query);
    final data = _api.extractData(response);
    return data is Map<String, dynamic> ? data : <String, dynamic>{};
  }

  /// `GET /owner-wallet/withdrawals.php` — paginated withdrawal history.
  Future<Map<String, dynamic>> getWithdrawals({
    int page = 1,
    int perPage = 20,
    String? status,
  }) async {
    final query = <String, dynamic>{
      'page': page,
      'per_page': perPage,
      if (status != null) 'status': status,
    };
    final response = await _api.get(ApiConstants.walletWithdrawals, queryParameters: query);
    final data = _api.extractData(response);
    return data is Map<String, dynamic> ? data : <String, dynamic>{};
  }

  /// `GET /owner-wallet/withdrawal-status.php?id=` — withdrawal + ledger timeline.
  Future<WithdrawalDetail> getWithdrawalDetail(int id) async {
    final response = await _api.get(ApiConstants.walletWithdrawalStatus(id));
    final data = _api.extractData(response);
    return WithdrawalDetail.fromJson(data is Map<String, dynamic> ? data : const {});
  }

  /// `POST /owner-wallet/withdraw.php` — request a withdrawal.
  Future<Map<String, dynamic>> requestWithdrawal({
    required double amount,
    int? payoutAccountId,
  }) async {
    final response = await _api.post(
      ApiConstants.walletWithdraw,
      data: {
        'amount': amount,
        if (payoutAccountId != null) 'payout_account_id': payoutAccountId,
      },
    );
    final data = _api.extractData(response);
    return data is Map<String, dynamic> ? data : <String, dynamic>{};
  }

  /// `POST /owner-wallet/withdrawal-cancel.php` — cancel a pending withdrawal.
  Future<void> cancelWithdrawal(int id) async {
    await _api.post(ApiConstants.walletCancelWithdrawal, data: {'id': id});
  }

  /// `GET /owner-wallet/payout-accounts.php` — saved payout instruments.
  Future<Map<String, dynamic>> getPayoutAccounts() async {
    final response = await _api.get(ApiConstants.walletPayoutAccounts);
    final data = _api.extractData(response);
    return data is Map<String, dynamic> ? data : <String, dynamic>{};
  }

  /// `POST /owner-wallet/payout-accounts.php` — add a bank or UPI instrument.
  Future<Map<String, dynamic>> addPayoutAccount(Map<String, dynamic> payload) async {
    final response = await _api.post(ApiConstants.walletPayoutAccounts, data: payload);
    final data = _api.extractData(response);
    return data is Map<String, dynamic> ? data : <String, dynamic>{};
  }

  /// `PUT /owner-wallet/payout-accounts.php` — set the default instrument.
  Future<void> setDefaultPayoutAccount(int id) async {
    await _api.put(ApiConstants.walletPayoutAccounts, data: {'id': id});
  }

  /// `DELETE /owner-wallet/payout-accounts.php?id=` — soft-remove an instrument.
  Future<void> removePayoutAccount(int id) async {
    await _api.delete(
      ApiConstants.walletPayoutAccounts,
      queryParameters: {'id': id},
    );
  }

  List<OwnerWalletLedgerEntry> parseLedger(dynamic data) {
    if (data is Map<String, dynamic> && data['items'] is List) {
      return (data['items'] as List)
          .map((e) => OwnerWalletLedgerEntry.fromJson(
              e is Map ? Map<String, dynamic>.from(e) : const {}))
          .toList();
    }
    return [];
  }

  List<OwnerWithdrawal> parseWithdrawals(dynamic data) {
    if (data is Map<String, dynamic> && data['items'] is List) {
      return (data['items'] as List)
          .map((e) => OwnerWithdrawal.fromJson(
              e is Map ? Map<String, dynamic>.from(e) : const {}))
          .toList();
    }
    return [];
  }

  List<OwnerPayoutAccount> parseAccounts(dynamic data) {
    if (data is Map<String, dynamic> && data['accounts'] is List) {
      return (data['accounts'] as List)
          .map((e) => OwnerPayoutAccount.fromJson(
              e is Map ? Map<String, dynamic>.from(e) : const {}))
          .toList();
    }
    return [];
  }

  int? totalPages(dynamic data) {
    if (data is Map<String, dynamic>) {
      final pagination = data['pagination'];
      if (pagination is Map) {
        return (pagination['total_pages'] as num?)?.toInt();
      }
    }
    return null;
  }
}