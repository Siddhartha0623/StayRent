import 'package:dio/dio.dart';
import '../config/constants.dart';
import '../models/tenancy.dart';
import 'api_service.dart';

class TenancyService {
  final ApiService _api = ApiService();

  Future<List<Tenancy>> getMyTenancies({String? status}) async {
    try {
      final params = <String, dynamic>{};
      if (status != null) params['status'] = status;

      final response = await _api.get(
        ApiConstants.tenancies,
        queryParameters: params,
      );
      final data = _api.extractData(response);
      if (data is List) {
        return data.map((json) => Tenancy.fromJson(json)).toList();
      }
      if (data is Map && data['items'] != null) {
        return (data['items'] as List).map((json) => Tenancy.fromJson(json)).toList();
      }
      if (data is Map && data['results'] != null) {
        return (data['results'] as List).map((json) => Tenancy.fromJson(json)).toList();
      }
      return [];
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<RentSchedule> getRentSchedule(int tenancyId) async {
    try {
      final response = await _api.get(ApiConstants.tenancySchedule(tenancyId));
      final data = _api.extractData(response);
      if (data is! Map<String, dynamic>) {
        throw Exception('Invalid rent schedule response');
      }
      final items = data['items'] is List
          ? (data['items'] as List).map((json) => RentInstallment.fromJson(json)).toList()
          : <RentInstallment>[];
      final summary =
          data['summary'] is Map<String, dynamic> ? data['summary'] : <String, dynamic>{};
      return RentSchedule(
        tenancyId: (data['tenancy_id'] ?? tenancyId).toInt(),
        paid: (summary['paid'] ?? 0).toDouble(),
        due: (summary['due'] ?? 0).toDouble(),
        items: items,
      );
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  /// Existing extension requests for a tenancy (via tenancy detail).
  Future<List<TenancyExtension>> getExtensions(int tenancyId) async {
    try {
      final response = await _api.get(ApiConstants.tenancyDetail(tenancyId));
      final data = _api.extractData(response);
      if (data is! Map<String, dynamic>) return <TenancyExtension>[];
      final list = data['extensions'];
      if (list is! List) return <TenancyExtension>[];
      return list.map((e) => TenancyExtension.fromJson(e)).toList();
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<void> requestExtension(int tenancyId, {required int days, String? reason}) async {
    try {
      await _api.post(
        ApiConstants.createExtension,
        data: {
          'tenancy_id': tenancyId,
          'requested_days': days,
          if (reason != null && reason.isNotEmpty) 'reason': reason,
        },
      );
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  String _handleError(DioException e) {
    if (e.response != null && e.response?.data != null) {
      final data = e.response!.data;
      if (data is Map<String, dynamic>) {
        return data['detail'] ?? data['message'] ?? 'An error occurred';
      }
    }
    return 'An error occurred';
  }
}