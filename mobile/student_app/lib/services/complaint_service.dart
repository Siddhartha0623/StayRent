import '../config/constants.dart';
import '../models/complaint.dart';
import 'api_service.dart';

class ComplaintService {
  final ApiService _api = ApiService();

  Future<Map<String, dynamic>> getComplaints({int page = 1}) async {
    final response = await _api.get(
      ApiConstants.complaints,
      queryParameters: {'page': page},
    );
    final data = _api.extractData(response);
    return data;
  }

  Future<void> createComplaint({
    required String targetType,
    required int targetId,
    required String subject,
    required String message,
  }) async {
    await _api.post(
      ApiConstants.createComplaint,
      data: {
        'target_type': targetType,
        'target_id': targetId,
        'subject': subject,
        'message': message,
      },
    );
  }

  List<Complaint> parseComplaints(dynamic data) {
    if (data is Map<String, dynamic> && data['items'] is List) {
      return (data['items'] as List)
          .map((json) => Complaint.fromJson(json))
          .toList();
    }
    if (data is List) {
      return data.map((json) => Complaint.fromJson(json)).toList();
    }
    return [];
  }
}
