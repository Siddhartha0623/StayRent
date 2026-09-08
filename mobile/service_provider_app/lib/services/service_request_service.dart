import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../config/constants.dart';
import '../models/service_request.dart';
import 'api_service.dart';

final serviceRequestServiceProvider = Provider<ServiceRequestService>((ref) {
  return ServiceRequestService(ref.read(apiServiceProvider));
});

class ServiceRequestService {
  final ApiService _api;

  ServiceRequestService(this._api);

  Future<List<ServiceRequest>> getAvailableRequests({int? categoryId, String? sort}) async {
    final queryParams = <String, dynamic>{};
    if (categoryId != null) queryParams['category'] = categoryId;
    if (sort != null) queryParams['sort'] = sort;

    final response = await _api.get(
      ApiConstants.serviceRequests,
      queryParameters: queryParams.isNotEmpty ? queryParams : null,
    );

    return _extractList(_api.extractData(response));
  }

  Future<List<ServiceRequest>> getMyRequests({String? status, int page = 1}) async {
    final queryParams = <String, dynamic>{'page': page};
    if (status != null) queryParams['status'] = status;

    final response = await _api.get(
      ApiConstants.serviceRequests,
      queryParameters: queryParams,
    );

    return _extractList(_api.extractData(response));
  }

  List<ServiceRequest> _extractList(dynamic data) {
    final dynamic results;
    if (data is List) {
      results = data;
    } else if (data is Map<String, dynamic>) {
      results = data['items'] ?? data['results'] ?? <dynamic>[];
    } else {
      results = <dynamic>[];
    }
    return (results as List)
        .map((json) => ServiceRequest.fromJson(json is Map<String, dynamic> ? json : <String, dynamic>{}))
        .toList();
  }

  Future<ServiceRequest> getRequestDetail(String id) async {
    final response = await _api.get(ApiConstants.serviceRequestById(id));
    final data = _api.extractData(response);
    return ServiceRequest.fromJson(data is Map<String, dynamic> ? data : <String, dynamic>{});
  }

  Future<ServiceRequest> acceptRequest(String id, {double? serviceAmount}) async {
    final response = await _api.post(
      ApiConstants.acceptRequest,
      data: {
        'id': id,
        if (serviceAmount != null) 'service_amount': serviceAmount,
      },
    );
    final data = _api.extractData(response);
    return ServiceRequest.fromJson(data is Map<String, dynamic> ? data : <String, dynamic>{});
  }

  Future<ServiceRequest> completeRequest(String id) async {
    final response = await _api.post(
      ApiConstants.completeRequest,
      data: {'id': id},
    );
    final data = _api.extractData(response);
    return ServiceRequest.fromJson(data is Map<String, dynamic> ? data : <String, dynamic>{});
  }

  Future<ServiceRequest> cancelRequest(String id) async {
    final response = await _api.post(
      ApiConstants.cancelRequest,
      data: {'id': id},
    );
    final data = _api.extractData(response);
    return ServiceRequest.fromJson(data is Map<String, dynamic> ? data : <String, dynamic>{});
  }
}
