import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../config/constants.dart';
import '../models/service_provider.dart';
import '../models/service_category.dart';
import 'api_service.dart';

final providerProfileServiceProvider = Provider<ProviderProfileService>((ref) {
  return ProviderProfileService(ref.read(apiServiceProvider));
});

class ProviderProfileService {
  final ApiService _api;

  ProviderProfileService(this._api);

  Future<ServiceProvider> getProfile() async {
    final response = await _api.get(ApiConstants.providerDashboard);
    final data = _api.extractData(response);
    final profile = data is Map<String, dynamic> ? data['profile'] : null;
    return ServiceProvider.fromJson(
      profile is Map<String, dynamic> ? profile : <String, dynamic>{},
    );
  }

  Future<ServiceProvider> updateProfile(Map<String, dynamic> data) async {
    final response = await _api.put(ApiConstants.providerProfile, data: data);
    return ServiceProvider.fromJson(response.data);
  }

  Future<ServiceProvider> updateAvailability(bool isAvailable) async {
    final response = await _api.put(
      ApiConstants.providerProfile,
      data: {'is_available': isAvailable},
    );
    return ServiceProvider.fromJson(response.data);
  }

  Future<List<ServiceCategory>> getCategories() async {
    final response = await _api.get(ApiConstants.serviceCategories);
    final data = response.data;
    final results = data is Map<String, dynamic> ? data['results'] ?? [] : data;
    return (results as List)
        .map((json) => ServiceCategory.fromJson(json))
        .toList();
  }

  Future<String> uploadProfileImage(String filePath) async {
    final response = await _api.uploadFile(
      ApiConstants.profilePhoto,
      filePath,
      fieldName: 'file',
    );
    return response.data['url'] ?? response.data['image'] ?? '';
  }
}
