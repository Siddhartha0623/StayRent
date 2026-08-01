import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../config/constants.dart';
import '../models/earnings_summary.dart';
import 'api_service.dart';

final earningsServiceProvider = Provider<EarningsService>((ref) {
  return EarningsService(ref.read(apiServiceProvider));
});

class EarningsService {
  final ApiService _api;

  EarningsService(this._api);

  Future<EarningsSummary> getEarningsSummary() async {
    final response = await _api.get(ApiConstants.providerDashboard);
    return EarningsSummary.fromJson(response.data);
  }

  Future<List<EarningsEntry>> getEarningsHistory({int page = 1}) async {
    final response = await _api.get(
      ApiConstants.providerDashboard,
      queryParameters: {'page': page},
    );
    final data = response.data;
    final results = data is Map<String, dynamic> ? data['results'] ?? [] : data;
    return (results as List)
        .map((json) => EarningsEntry.fromJson(json))
        .toList();
  }
}
