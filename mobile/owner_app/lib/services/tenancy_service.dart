import '../config/constants.dart';
import '../models/tenancy.dart';
import 'api_service.dart';

class TenancyService {
  final _api = ApiService();

  Future<List<OwnerTenancy>> getTenancies({String? status}) async {
    final params = <String, dynamic>{};
    if (status != null) params['status'] = status;
    final response = await _api.get(ApiConstants.tenancies, queryParameters: params);
    final data = _api.extractData(response);
    if (data is List) return data.map((e) => OwnerTenancy.fromJson(e)).toList();
    if (data is Map && data['items'] != null) {
      return (data['items'] as List).map((e) => OwnerTenancy.fromJson(e)).toList();
    }
    return [];
  }

  Future<OwnerTenancy> getTenancyDetail(int id) async {
    final response = await _api.get(ApiConstants.tenancyDetail(id));
    final data = _api.extractData(response);
    if (data is! Map<String, dynamic>) {
      throw Exception('Invalid tenancy response');
    }
    return OwnerTenancy.fromJson(data);
  }

  Future<Map<String, dynamic>> completeTenancy(int id, {String? depositRefundNote}) async {
    final response = await _api.post(
      ApiConstants.completeTenancy,
      data: {
        'id': id,
        if (depositRefundNote != null && depositRefundNote.isNotEmpty)
          'deposit_refund_note': depositRefundNote,
      },
    );
    if (response.data is Map<String, dynamic>) return response.data;
    return <String, dynamic>{};
  }

  Future<Map<String, dynamic>> reviewExtension(int extensionId, String action) async {
    final response = await _api.post(
      ApiConstants.reviewExtension,
      data: {
        'extension_id': extensionId,
        'action': action,
      },
    );
    if (response.data is Map<String, dynamic>) return response.data;
    return <String, dynamic>{};
  }

  Future<Map<String, dynamic>> createSettlement(
    int tenancyId, {
    required String type,
    required String direction,
    required double amount,
    String? note,
  }) async {
    final response = await _api.post(
      ApiConstants.createSettlement,
      data: {
        'tenancy_id': tenancyId,
        'type': type,
        'direction': direction,
        'amount': amount,
        if (note != null && note.isNotEmpty) 'note': note,
      },
    );
    if (response.data is Map<String, dynamic>) return response.data;
    return <String, dynamic>{};
  }
}