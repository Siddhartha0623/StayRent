import '../config/constants.dart';
import '../models/owner_verification.dart';
import 'api_service.dart';

class VerificationService {
  final _api = ApiService();

  Future<Map<String, dynamic>> submitVerification(Map<String, dynamic> data) async {
    final response = await _api.post(ApiConstants.ownerVerify, data: data);
    return response.data;
  }

  Future<OwnerVerification?> getVerificationStatus() async {
    try {
      final response = await _api.get(ApiConstants.verificationStatus);
      final data = response.data['verification'];
      if (data != null) return OwnerVerification.fromJson(data);
      return null;
    } catch (_) {
      return null;
    }
  }
}
