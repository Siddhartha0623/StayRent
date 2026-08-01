import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/service_category.dart';
import '../models/service_provider.dart';
import '../models/service_request.dart';
import '../services/service_service.dart';

class ServiceState {
  final List<ServiceCategory> categories;
  final List<ServiceProviderModel> providers;
  final List<ServiceRequest> requests;
  final bool isLoadingCategories;
  final bool isLoadingProviders;
  final bool isLoadingRequests;
  final bool isCreatingRequest;
  final String? error;
  final String? successMessage;

  ServiceState({
    this.categories = const [],
    this.providers = const [],
    this.requests = const [],
    this.isLoadingCategories = false,
    this.isLoadingProviders = false,
    this.isLoadingRequests = false,
    this.isCreatingRequest = false,
    this.error,
    this.successMessage,
  });

  ServiceState copyWith({
    List<ServiceCategory>? categories,
    List<ServiceProviderModel>? providers,
    List<ServiceRequest>? requests,
    bool? isLoadingCategories,
    bool? isLoadingProviders,
    bool? isLoadingRequests,
    bool? isCreatingRequest,
    String? error,
    String? successMessage,
    bool clearError = false,
    bool clearSuccess = false,
  }) {
    return ServiceState(
      categories: categories ?? this.categories,
      providers: providers ?? this.providers,
      requests: requests ?? this.requests,
      isLoadingCategories: isLoadingCategories ?? this.isLoadingCategories,
      isLoadingProviders: isLoadingProviders ?? this.isLoadingProviders,
      isLoadingRequests: isLoadingRequests ?? this.isLoadingRequests,
      isCreatingRequest: isCreatingRequest ?? this.isCreatingRequest,
      error: clearError ? null : (error ?? this.error),
      successMessage: clearSuccess ? null : (successMessage ?? this.successMessage),
    );
  }
}

class ServiceNotifier extends StateNotifier<ServiceState> {
  final ServiceService _service = ServiceService();

  ServiceNotifier() : super(ServiceState()) {
    fetchCategories();
    fetchServiceRequests();
  }

  Future<void> fetchCategories() async {
    state = state.copyWith(isLoadingCategories: true, clearError: true);
    try {
      final categories = await _service.getCategories();
      state = state.copyWith(
        categories: categories,
        isLoadingCategories: false,
      );
    } catch (e) {
      state = state.copyWith(
        isLoadingCategories: false,
        error: e.toString(),
      );
    }
  }

  Future<void> fetchProviders(String categoryId, {double? lat, double? lng}) async {
    state = state.copyWith(isLoadingProviders: true, clearError: true);
    try {
      final providers = await _service.getProviders(
        categoryId,
        latitude: lat,
        longitude: lng,
      );
      state = state.copyWith(
        providers: providers,
        isLoadingProviders: false,
      );
    } catch (e) {
      state = state.copyWith(
        isLoadingProviders: false,
        error: e.toString(),
      );
    }
  }

  Future<bool> createServiceRequest({
    required String providerId,
    required String description,
    required DateTime serviceDate,
    String? serviceTime,
    String? notes,
  }) async {
    state = state.copyWith(isCreatingRequest: true, clearError: true);
    try {
      await _service.createServiceRequest(
        providerId: providerId,
        description: description,
        serviceDate: serviceDate,
        serviceTime: serviceTime,
        notes: notes,
      );
      state = state.copyWith(
        isCreatingRequest: false,
        successMessage: 'Service request created successfully',
      );
      await fetchServiceRequests();
      return true;
    } catch (e) {
      state = state.copyWith(
        isCreatingRequest: false,
        error: e.toString(),
      );
      return false;
    }
  }

  Future<void> fetchServiceRequests({String? status}) async {
    state = state.copyWith(isLoadingRequests: true, clearError: true);
    try {
      final requests = await _service.getServiceRequests(status: status);
      state = state.copyWith(
        requests: requests,
        isLoadingRequests: false,
      );
    } catch (e) {
      state = state.copyWith(
        isLoadingRequests: false,
        error: e.toString(),
      );
    }
  }

  Future<bool> cancelServiceRequest(String id) async {
    try {
      await _service.cancelServiceRequest(id);
      await fetchServiceRequests();
      return true;
    } catch (e) {
      state = state.copyWith(error: e.toString());
      return false;
    }
  }

  void clearMessages() {
    state = state.copyWith(clearError: true, clearSuccess: true);
  }
}

final serviceProvider = StateNotifierProvider<ServiceNotifier, ServiceState>((ref) {
  return ServiceNotifier();
});
