import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/subscription_plan.dart';
import '../models/owner_subscription.dart';
import '../services/subscription_service.dart';

class SubscriptionState {
  final List<SubscriptionPlan> plans;
  final OwnerSubscription? currentSubscription;
  final bool loading;
  final String? error;

  SubscriptionState({
    this.plans = const [],
    this.currentSubscription,
    this.loading = false,
    this.error,
  });

  SubscriptionState copyWith({
    List<SubscriptionPlan>? plans,
    OwnerSubscription? currentSubscription,
    bool? loading,
    String? error,
  }) {
    return SubscriptionState(
      plans: plans ?? this.plans,
      currentSubscription: currentSubscription ?? this.currentSubscription,
      loading: loading ?? this.loading,
      error: error,
    );
  }
}

class SubscriptionNotifier extends StateNotifier<SubscriptionState> {
  final _service = SubscriptionService();

  SubscriptionNotifier() : super(SubscriptionState());

  Future<void> fetchPlans() async {
    try {
      final plans = await _service.getPlans();
      state = state.copyWith(plans: plans);
    } catch (e) {
      state = state.copyWith(error: e.toString());
    }
  }

  Future<void> fetchCurrentSubscription() async {
    state = state.copyWith(loading: true);
    try {
      final sub = await _service.getCurrentSubscription();
      state = state.copyWith(currentSubscription: sub, loading: false);
    } catch (e) {
      state = state.copyWith(loading: false, error: e.toString());
    }
  }

  /// Returns the gateway checkout payload when the server created a pending
  /// (razorpay) subscription, or null when the subscription was activated
  /// immediately (manual driver / free plan).
  Future<Map<String, dynamic>?> subscribe(int planId, {String? paymentMethod}) async {
    state = state.copyWith(loading: true);
    try {
      final checkout = await _service.subscribe(planId, paymentMethod: paymentMethod);
      await fetchCurrentSubscription();
      return checkout;
    } catch (e) {
      state = state.copyWith(loading: false, error: e.toString());
      return null;
    }
  }

  Future<bool> confirmSubscription(int paymentOrderId) async {
    state = state.copyWith(loading: true);
    try {
      await _service.pollPaymentStatus(paymentOrderId);
      await fetchCurrentSubscription();
      return true;
    } catch (e) {
      state = state.copyWith(loading: false, error: e.toString());
      return false;
    }
  }

  Future<bool> cancelSubscription() async {
    try {
      await _service.cancelSubscription();
      await fetchCurrentSubscription();
      return true;
    } catch (e) {
      return false;
    }
  }
}

final subscriptionProvider = StateNotifierProvider<SubscriptionNotifier, SubscriptionState>((ref) {
  return SubscriptionNotifier();
});
