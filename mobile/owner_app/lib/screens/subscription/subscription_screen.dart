import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../config/theme.dart';
import '../../providers/subscription_provider.dart';
import '../../services/razorpay_service.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/loading_shimmer.dart';

class SubscriptionScreen extends ConsumerStatefulWidget {
  const SubscriptionScreen({super.key});

  @override
  ConsumerState<SubscriptionScreen> createState() => _SubscriptionScreenState();
}

class _SubscriptionScreenState extends ConsumerState<SubscriptionScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref.read(subscriptionProvider.notifier).fetchPlans();
      ref.read(subscriptionProvider.notifier).fetchCurrentSubscription();
    });
  }

  @override
  Widget build(BuildContext context) {
    final subState = ref.watch(subscriptionProvider);
    final current = subState.currentSubscription;
    return Scaffold(
      appBar: AppBar(title: const Text('Subscription')),
      body: subState.loading
          ? const LoadingShimmer()
          : SingleChildScrollView(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (current != null) ...[
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(20),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                Icon(current.isActive ? Icons.verified : Icons.warning_amber,
                                  color: current.isActive ? AppColors.secondary : AppColors.warning),
                                const SizedBox(width: 8),
                                Text(current.planName,
                                  style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                                const Spacer(),
                                Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                                  decoration: BoxDecoration(
                                    color: current.isActive
                                        ? AppColors.secondary.withValues(alpha: 0.1)
                                        : current.isPending
                                            ? AppColors.warning.withValues(alpha: 0.1)
                                            : AppColors.error.withValues(alpha: 0.1),
                                    borderRadius: BorderRadius.circular(12),
                                  ),
                                  child: Text(current.statusLabel,
                                    style: TextStyle(
                                      color: current.isActive
                                          ? AppColors.secondary
                                          : current.isPending
                                              ? AppColors.warning
                                              : AppColors.error,
                                      fontWeight: FontWeight.w600, fontSize: 12)),
                                ),
                              ],
                            ),
                            const SizedBox(height: 16),
                            _detailRow('Price', '₹${current.paymentAmount.toStringAsFixed(0)}'),
                            _detailRow('Start Date', current.startDate),
                            _detailRow('End Date', current.endDate),
                            _detailRow('Days Remaining', '${current.daysRemaining} days'),
                            if (current.isActive) ...[
                              const SizedBox(height: 16),
                              OutlinedButton(
                                onPressed: () => _confirmCancel(),
                                style: OutlinedButton.styleFrom(foregroundColor: AppColors.error),
                                child: const Text('Cancel Subscription'),
                              ),
                            ],
                          ],
                        ),
                      ),
                    ),
                    const SizedBox(height: 24),
                  ],
                  const Text('Available Plans', style: TextStyle(fontSize: 20, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 16),
                  ...subState.plans.map((plan) => Card(
                    margin: const EdgeInsets.only(bottom: 12),
                    child: Padding(
                      padding: const EdgeInsets.all(20),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(plan.name, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                          const SizedBox(height: 4),
                          Text(plan.description, style: TextStyle(color: AppColors.grey)),
                          const SizedBox(height: 8),
                          Text('₹${plan.price.toStringAsFixed(0)} / ${plan.durationLabel}',
                            style: const TextStyle(fontSize: 22, fontWeight: FontWeight.bold, color: AppColors.primary)),
                          const SizedBox(height: 4),
                          Text('Max ${plan.maxProperties} properties', style: TextStyle(color: AppColors.grey, fontSize: 13)),
                          if (plan.features.isNotEmpty) ...[
                            const SizedBox(height: 12),
                            ...plan.features.map((f) => Padding(
                              padding: const EdgeInsets.only(bottom: 4),
                              child: Row(
                                children: [
                                  const Icon(Icons.check_circle, size: 16, color: AppColors.secondary),
                                  const SizedBox(width: 8),
                                  Text(f, style: const TextStyle(fontSize: 13)),
                                ],
                              ),
                            )),
                          ],
                          const SizedBox(height: 16),
                          CustomButton(
                            text: current?.planId == plan.id ? 'Current Plan' : 'Subscribe',
                            isLoading: subState.loading,
                            onPressed: current?.planId == plan.id ? null : () => _subscribe(plan.id),
                          ),
                        ],
                      ),
                    ),
                  )),
                ],
              ),
            ),
    );
  }

  Widget _detailRow(String label, String value) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: TextStyle(color: AppColors.grey, fontSize: 14)),
          Text(value, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
        ],
      ),
    );
  }

  void _subscribe(int planId) async {
    final checkout = await ref.read(subscriptionProvider.notifier).subscribe(planId);
    if (!mounted) return;

    if (checkout == null) {
      // Manual/immediate driver (dev) - already active.
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Subscribed successfully!'), backgroundColor: AppColors.secondary));
      return;
    }

    // Razorpay driver: complete the gateway checkout, then wait for the
    // signed webhook to activate the subscription.
    final rzp = RazorpayService();
    var ok = false;
    try {
      await rzp.checkout(
        key: checkout['key_id'] as String,
        orderId: checkout['gateway_order_id'] as String,
        amountPaise: (checkout['amount'] as num).toDouble().round() * 100,
        currency: checkout['currency'] as String,
        description: 'StayRent Owner Plan',
      );
      ok = await ref.read(subscriptionProvider.notifier)
          .confirmSubscription(checkout['payment_order_id'] as int);
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(e.toString()), backgroundColor: AppColors.error));
      }
    } finally {
      rzp.close();
    }

    if (ok && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Subscription activated!'), backgroundColor: AppColors.secondary));
    }
  }

  void _confirmCancel() {
    showDialog(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Cancel Subscription'),
        content: const Text('Are you sure? You will lose access to premium features.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('No')),
          TextButton(
            onPressed: () async {
              Navigator.pop(context);
              await ref.read(subscriptionProvider.notifier).cancelSubscription();
            },
            child: const Text('Yes, Cancel', style: TextStyle(color: AppColors.error)),
          ),
        ],
      ),
    );
  }
}
