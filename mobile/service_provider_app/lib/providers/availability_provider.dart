import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../services/provider_profile_service.dart';

enum AvailabilityStatus { initial, loading, loaded, error }

class AvailabilityState {
  final AvailabilityStatus status;
  final bool isAvailable;
  final String? serviceArea;
  final double? latitude;
  final double? longitude;
  final String? error;

  AvailabilityState({
    this.status = AvailabilityStatus.initial,
    this.isAvailable = true,
    this.serviceArea,
    this.latitude,
    this.longitude,
    this.error,
  });

  AvailabilityState copyWith({
    AvailabilityStatus? status,
    bool? isAvailable,
    String? serviceArea,
    double? latitude,
    double? longitude,
    String? error,
  }) {
    return AvailabilityState(
      status: status ?? this.status,
      isAvailable: isAvailable ?? this.isAvailable,
      serviceArea: serviceArea ?? this.serviceArea,
      latitude: latitude ?? this.latitude,
      longitude: longitude ?? this.longitude,
      error: error,
    );
  }
}

class AvailabilityNotifier extends StateNotifier<AvailabilityState> {
  final ProviderProfileService _service;

  AvailabilityNotifier(this._service) : super(AvailabilityState());

  Future<void> loadProfile() async {
    state = state.copyWith(status: AvailabilityStatus.loading, error: null);
    try {
      final profile = await _service.getProfile();
      state = state.copyWith(
        status: AvailabilityStatus.loaded,
        isAvailable: profile.isAvailable,
        serviceArea: profile.serviceArea,
        latitude: profile.latitude,
        longitude: profile.longitude,
      );
    } catch (e) {
      state = state.copyWith(
        status: AvailabilityStatus.error,
        error: e.toString(),
      );
    }
  }

  Future<void> toggleAvailability() async {
    final newAvailability = !state.isAvailable;
    state = state.copyWith(isAvailable: newAvailability, error: null);
    try {
      await _service.updateAvailability(newAvailability);
    } catch (e) {
      state = state.copyWith(
        isAvailable: !newAvailability,
        error: e.toString(),
      );
    }
  }

  Future<void> updateServiceArea({
    String? serviceArea,
    double? latitude,
    double? longitude,
  }) async {
    state = state.copyWith(error: null);
    try {
      final data = <String, dynamic>{};
      if (serviceArea != null) data['service_area'] = serviceArea;
      if (latitude != null) data['latitude'] = latitude;
      if (longitude != null) data['longitude'] = longitude;
      await _service.updateProfile(data);
      state = state.copyWith(
        serviceArea: serviceArea ?? state.serviceArea,
        latitude: latitude ?? state.latitude,
        longitude: longitude ?? state.longitude,
      );
    } catch (e) {
      state = state.copyWith(error: e.toString());
    }
  }

  void clearError() {
    state = state.copyWith(error: null);
  }
}

final availabilityProvider =
    StateNotifierProvider<AvailabilityNotifier, AvailabilityState>((ref) {
  return AvailabilityNotifier(ref.read(providerProfileServiceProvider));
});
