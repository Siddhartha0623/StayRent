import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:geolocator/geolocator.dart';
import 'package:geocoding/geocoding.dart';

enum LocationStatus { initial, loading, loaded, error }

class LocationState {
  final LocationStatus status;
  final double? latitude;
  final double? longitude;
  final String? address;
  final String? error;

  LocationState({
    this.status = LocationStatus.initial,
    this.latitude,
    this.longitude,
    this.address,
    this.error,
  });

  LocationState copyWith({
    LocationStatus? status,
    double? latitude,
    double? longitude,
    String? address,
    String? error,
  }) {
    return LocationState(
      status: status ?? this.status,
      latitude: latitude ?? this.latitude,
      longitude: longitude ?? this.longitude,
      address: address ?? this.address,
      error: error,
    );
  }
}

class LocationNotifier extends StateNotifier<LocationState> {
  LocationNotifier() : super(LocationState());

  Future<void> getCurrentLocation() async {
    state = state.copyWith(status: LocationStatus.loading, error: null);
    try {
      bool serviceEnabled = await Geolocator.isLocationServiceEnabled();
      if (!serviceEnabled) {
        state = state.copyWith(
          status: LocationStatus.error,
          error: 'Location services are disabled. Please enable them.',
        );
        return;
      }

      LocationPermission permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied) {
        permission = await Geolocator.requestPermission();
        if (permission == LocationPermission.denied) {
          state = state.copyWith(
            status: LocationStatus.error,
            error: 'Location permission denied.',
          );
          return;
        }
      }

      if (permission == LocationPermission.deniedForever) {
        state = state.copyWith(
          status: LocationStatus.error,
          error: 'Location permission permanently denied. Please enable in settings.',
        );
        return;
      }

      final position = await Geolocator.getCurrentPosition(
        desiredAccuracy: LocationAccuracy.high,
      );

      String? address;
      try {
        List<Placemark> placemarks = await placemarkFromCoordinates(
          position.latitude,
          position.longitude,
        );
        if (placemarks.isNotEmpty) {
          final place = placemarks.first;
          address = '${place.street}, ${place.subLocality}, ${place.locality}';
        }
      } catch (_) {}

      state = state.copyWith(
        status: LocationStatus.loaded,
        latitude: position.latitude,
        longitude: position.longitude,
        address: address,
      );
    } catch (e) {
      state = state.copyWith(
        status: LocationStatus.error,
        error: e.toString(),
      );
    }
  }
}

final locationProvider =
    StateNotifierProvider<LocationNotifier, LocationState>((ref) {
  return LocationNotifier();
});
