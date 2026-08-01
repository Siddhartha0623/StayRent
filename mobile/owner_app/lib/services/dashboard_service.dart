import '../config/constants.dart';
import 'api_service.dart';

class DashboardService {
  final _api = ApiService();

  Future<Map<String, dynamic>> getDashboard() async {
    final response = await _api.get(ApiConstants.ownerDashboard);
    final data = response.data;
    return data is Map<String, dynamic> ? (data['data'] ?? data) : data;
  }
}
