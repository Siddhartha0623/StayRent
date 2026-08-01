import '../config/constants.dart';
import '../models/subscription_plan.dart';
import '../models/owner_subscription.dart';
import 'api_service.dart';

class SubscriptionService {
  final _api = ApiService();

  Future<List<SubscriptionPlan>> getPlans() async {
    final response = await _api.get(ApiConstants.subscriptionPlans);
    final data = response.data['plans'] ?? response.data;
    if (data is List) return data.map((e) => SubscriptionPlan.fromJson(e)).toList();
    return [];
  }

  Future<Map<String, dynamic>> subscribe(int planId, {String? paymentMethod}) async {
    final response = await _api.post(ApiConstants.subscribe, data: {
      'plan_id': planId,
      'payment_method': paymentMethod ?? 'upi',
    });
    return response.data;
  }

  Future<OwnerSubscription?> getCurrentSubscription() async {
    try {
      final response = await _api.get(ApiConstants.currentSubscription);
      final data = response.data['subscription'];
      if (data != null) return OwnerSubscription.fromJson(data);
      return null;
    } catch (_) {
      return null;
    }
  }

  Future<Map<String, dynamic>> cancelSubscription() async {
    final response = await _api.post(ApiConstants.cancelSubscription);
    return response.data;
  }
}
