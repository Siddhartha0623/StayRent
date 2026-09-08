import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/service_request.dart';
import '../services/service_request_service.dart';

enum RequestsStatus { initial, loading, loaded, error }

class RequestsState {
  final RequestsStatus status;
  final List<ServiceRequest> availableRequests;
  final List<ServiceRequest> myRequests;
  final String? error;
  final String? selectedStatus;

  RequestsState({
    this.status = RequestsStatus.initial,
    this.availableRequests = const [],
    this.myRequests = const [],
    this.error,
    this.selectedStatus,
  });

  RequestsState copyWith({
    RequestsStatus? status,
    List<ServiceRequest>? availableRequests,
    List<ServiceRequest>? myRequests,
    String? error,
    String? selectedStatus,
  }) {
    return RequestsState(
      status: status ?? this.status,
      availableRequests: availableRequests ?? this.availableRequests,
      myRequests: myRequests ?? this.myRequests,
      error: error,
      selectedStatus: selectedStatus ?? this.selectedStatus,
    );
  }
}

class RequestsNotifier extends StateNotifier<RequestsState> {
  final ServiceRequestService _service;

  RequestsNotifier(this._service) : super(RequestsState());

  Future<void> fetchAvailable({int? categoryId, String? sort}) async {
    state = state.copyWith(status: RequestsStatus.loading, error: null);
    try {
      final requests = await _service.getAvailableRequests(
        categoryId: categoryId,
        sort: sort,
      );
      state = state.copyWith(
        status: RequestsStatus.loaded,
        availableRequests: requests,
      );
    } catch (e) {
      state = state.copyWith(
        status: RequestsStatus.error,
        error: e.toString(),
      );
    }
  }

  Future<void> fetchMy({String? status, int page = 1}) async {
    state = state.copyWith(status: RequestsStatus.loading, error: null);
    try {
      final requests = await _service.getMyRequests(status: status, page: page);
      state = state.copyWith(
        status: RequestsStatus.loaded,
        myRequests: _mergeById(state.myRequests, requests),
        selectedStatus: status,
      );
    } catch (e) {
      state = state.copyWith(
        status: RequestsStatus.error,
        error: e.toString(),
      );
    }
  }

  List<ServiceRequest> _mergeById(
    List<ServiceRequest> current,
    List<ServiceRequest> incoming,
  ) {
    final byId = <String, ServiceRequest>{};
    for (final request in [...current, ...incoming]) {
      byId[request.id.toString()] = request;
    }
    return byId.values.toList();
  }

  Future<void> accept(String id, {double? serviceAmount}) async {
    try {
      final updated = await _service.acceptRequest(id, serviceAmount: serviceAmount);
      state = state.copyWith(
        availableRequests: state.availableRequests
            .where((r) => r.id.toString() != id)
            .toList(),
        myRequests: [updated, ...state.myRequests],
      );
    } catch (e) {
      state = state.copyWith(error: e.toString());
    }
  }

  Future<void> complete(String id) async {
    try {
      final updated = await _service.completeRequest(id);
      state = state.copyWith(
        myRequests: state.myRequests
            .map((r) => r.id.toString() == id ? updated : r)
            .toList(),
      );
    } catch (e) {
      state = state.copyWith(error: e.toString());
    }
  }

  Future<void> cancel(String id) async {
    try {
      final updated = await _service.cancelRequest(id);
      state = state.copyWith(
        myRequests: state.myRequests
            .map((r) => r.id.toString() == id ? updated : r)
            .toList(),
      );
    } catch (e) {
      state = state.copyWith(error: e.toString());
    }
  }

  void clearError() {
    state = state.copyWith(error: null);
  }
}

final serviceRequestProvider =
    StateNotifierProvider<RequestsNotifier, RequestsState>((ref) {
  return RequestsNotifier(ref.read(serviceRequestServiceProvider));
});
