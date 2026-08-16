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

  /// Subscribe to a plan. In the manual (dev) driver the subscription activates
  /// immediately and null is returned. In the razorpay (production) driver the
  /// subscription is created 'pending' and the gateway checkout payload is
  /// returned - the plan only activates after the signed payment webhook.
  Future<Map<String, dynamic>?> subscribe(int planId, {String? paymentMethod}) async {
    final response = await _api.post(ApiConstants.subscribe, data: {
      'plan_id': planId,
      'payment_method': paymentMethod ?? 'upi',
    });
    final data = _api.extractData(response);
    if (data is! Map<String, dynamic>) return null;
    final po = data['payment_order'];
    if (po is Map<String, dynamic>) return Map<String, dynamic>.from(po);
    return null;
  }

  /// Poll the server-side payment order until it settles (webhook-driven).
  Future<void> pollPaymentStatus(int paymentOrderId) async {
    for (var attempt = 0; attempt < 10; attempt++) {
      await Future<void>.delayed(const Duration(seconds: 3));
      try {
        final response = await _api.get(ApiConstants.paymentStatus(paymentOrderId.toString()));
        final data = _api.extractData(response);
        final status = data is Map<String, dynamic> ? data['status'] : null;
        if (status == 'paid') return;
        if (status == 'failed') {
          throw Exception('Payment could not be completed. Please try again.');
        }
      } catch (e) {
        if (e is Exception && e.toString().contains('could not be completed')) rethrow;
        // transient errors keep polling
      }
    }
    throw Exception('We could not confirm your payment yet. Check your subscription shortly.');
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
