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

    final data = response.data;
    final results = data is Map<String, dynamic> ? data['results'] ?? [] : data;
    return (results as List).map((json) => ServiceRequest.fromJson(json)).toList();
  }

  Future<List<ServiceRequest>> getMyRequests({String? status, int page = 1}) async {
    final queryParams = <String, dynamic>{'page': page};
    if (status != null) queryParams['status'] = status;

    final response = await _api.get(
      ApiConstants.serviceRequests,
      queryParameters: queryParams,
    );

    final data = response.data;
    final results = data is Map<String, dynamic> ? data['results'] ?? [] : data;
    return (results as List).map((json) => ServiceRequest.fromJson(json)).toList();
  }

  Future<ServiceRequest> getRequestDetail(String id) async {
    final response = await _api.get(ApiConstants.serviceRequestById(id));
    return ServiceRequest.fromJson(response.data);
  }

  Future<ServiceRequest> acceptRequest(String id) async {
    final response = await _api.post(
      ApiConstants.acceptRequest,
      data: {'id': id},
    );
    return ServiceRequest.fromJson(response.data);
  }

  Future<ServiceRequest> completeRequest(String id) async {
    final response = await _api.post(
      ApiConstants.completeRequest,
      data: {'id': id},
    );
    return ServiceRequest.fromJson(response.data);
  }

  Future<ServiceRequest> cancelRequest(String id) async {
    final response = await _api.post(
      ApiConstants.cancelRequest,
      data: {'id': id},
    );
    return ServiceRequest.fromJson(response.data);
  }
}
