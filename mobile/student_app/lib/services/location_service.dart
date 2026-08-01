import 'package:geolocator/geolocator.dart';
import 'package:geocoding/geocoding.dart';
import '../config/constants.dart';
import '../models/nearby_location.dart';
import 'api_service.dart';

class LocationService {
  final ApiService _api = ApiService();

  Future<Position> getCurrentLocation() async {
    bool serviceEnabled = await Geolocator.isLocationServiceEnabled();
    if (!serviceEnabled) {
      throw Exception('Location services are disabled.');
    }

    LocationPermission permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
      if (permission == LocationPermission.denied) {
        throw Exception('Location permissions denied.');
      }
    }

    if (permission == LocationPermission.deniedForever) {
      throw Exception('Location permissions permanently denied.');
    }

    return await Geolocator.getCurrentPosition(
      desiredAccuracy: LocationAccuracy.high,
    );
  }

  Future<String> getAddressFromCoords(double latitude, double longitude) async {
    try {
      List<Placemark> placemarks = await placemarkFromCoordinates(latitude, longitude);
      if (placemarks.isNotEmpty) {
        final place = placemarks.first;
        final parts = <String>[];
        if (place.street != null && place.street!.isNotEmpty) parts.add(place.street!);
        if (place.subLocality != null && place.subLocality!.isNotEmpty) parts.add(place.subLocality!);
        if (place.locality != null && place.locality!.isNotEmpty) parts.add(place.locality!);
        if (place.administrativeArea != null && place.administrativeArea!.isNotEmpty) {
          parts.add(place.administrativeArea!);
        }
        return parts.join(', ');
      }
      return '';
    } catch (e) {
      return '';
    }
  }

  Future<List<NearbyLocation>> getNearbyPlaces(
    double latitude,
    double longitude, {
    String type = 'hospital',
  }) async {
    try {
      final response = await _api.get(
        ApiConstants.nearbyPlaces,
        queryParameters: {
          'latitude': latitude,
          'longitude': longitude,
          'type': type,
        },
      );
      final data = response.data;
      if (data is List) {
        return data.map((json) => NearbyLocation.fromJson(json)).toList();
      }
      if (data['results'] != null) {
        return (data['results'] as List).map((json) => NearbyLocation.fromJson(json)).toList();
      }
      return [];
    } catch (_) {
      return [];
    }
  }
}
