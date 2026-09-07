import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../config/constants.dart';
import '../models/wallet.dart';
import 'api_service.dart';

final walletServiceProvider = Provider<WalletService>((ref) {
  return WalletService(ref.read(apiServiceProvider));
});

class WalletService {
  final ApiService _api;

  WalletService(this._api);

  Future<WalletSummary> getOverview() async {
    final response = await _api.get(ApiConstants.walletOverview);
    final data = _api.extractData(response);
    return WalletSummary.fromJson(Map<String, dynamic>.from(data));
  }

  Future<List<Withdrawal>> getHistory({int page = 1}) async {
    final response = await _api.get(
      ApiConstants.walletHistory,
      queryParameters: {'page': page},
    );
    final data = _api.extractData(response);
    final items = data['items'] ?? [];
    return (items as List)
        .map((json) => Withdrawal.fromJson(Map<String, dynamic>.from(json)))
        .toList();
  }

  Future<Withdrawal> getWithdrawalDetail(int id) async {
    final response = await _api.get(
      ApiConstants.walletDetail,
      queryParameters: {'id': id},
    );
    final data = _api.extractData(response);
    return Withdrawal.fromJson(Map<String, dynamic>.from(data));
  }

  Future<Map<String, dynamic>> requestWithdrawal({
    required double amount,
    required String method,
    String? upiId,
    String? upiHolder,
    String? bankName,
    String? accountHolder,
    String? accountNumber,
    String? ifscCode,
  }) async {
    final body = <String, dynamic>{
      'amount': amount,
      'method': method,
    };

    if (method == 'upi') {
      if (upiId != null) body['upi_id'] = upiId;
      if (upiHolder != null) body['upi_holder'] = upiHolder;
    } else {
      if (bankName != null) body['bank_name'] = bankName;
      if (accountHolder != null) body['account_holder'] = accountHolder;
      if (accountNumber != null) body['account_number'] = accountNumber;
      if (ifscCode != null) body['ifsc_code'] = ifscCode;
    }

    final response = await _api.post(ApiConstants.walletWithdraw, data: body);
    return Map<String, dynamic>.from(_api.extractData(response));
  }

  Future<void> cancelWithdrawal(int id) async {
    await _api.post(ApiConstants.walletCancel, data: {'id': id});
  }
}
