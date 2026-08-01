import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:geolocator/geolocator.dart';
import '../services/location_service.dart';

class LocationState {
  final Position? currentPosition;
  final String? currentAddress;
  final bool isLoading;
  final bool hasPermission;
  final String? error;

  LocationState({
    this.currentPosition,
    this.currentAddress,
    this.isLoading = false,
    this.hasPermission = false,
    this.error,
  });

  LocationState copyWith({
    Position? currentPosition,
    String? currentAddress,
    bool? isLoading,
    bool? hasPermission,
    String? error,
    bool clearError = false,
  }) {
    return LocationState(
      currentPosition: currentPosition ?? this.currentPosition,
      currentAddress: currentAddress ?? this.currentAddress,
      isLoading: isLoading ?? this.isLoading,
      hasPermission: hasPermission ?? this.hasPermission,
      error: clearError ? null : (error ?? this.error),
    );
  }

  double get latitude => currentPosition?.latitude ?? 28.6139;
  double get longitude => currentPosition?.longitude ?? 77.2090;
  bool get isLoaded => currentPosition != null;
}

class LocationNotifier extends StateNotifier<LocationState> {
  final LocationService _service = LocationService();

  LocationNotifier() : super(LocationState());

  Future<void> getCurrentLocation() async {
    state = state.copyWith(isLoading: true, clearError: true);
    try {
      final position = await _service.getCurrentLocation();
      final address = await _service.getAddressFromCoords(
        position.latitude,
        position.longitude,
      );
      state = state.copyWith(
        currentPosition: position,
        currentAddress: address,
        hasPermission: true,
        isLoading: false,
      );
    } catch (e) {
      state = state.copyWith(
        isLoading: false,
        hasPermission: false,
        error: e.toString(),
      );
    }
  }

  void updateLocation(Position position) {
    state = state.copyWith(
      currentPosition: position,
      isLoading: false,
    );
  }
}

final locationProvider = StateNotifierProvider<LocationNotifier, LocationState>((ref) {
  return LocationNotifier();
});
