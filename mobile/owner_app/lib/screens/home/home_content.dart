import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../config/theme.dart';
import '../../config/constants.dart';
import '../../providers/auth_provider.dart';
import '../../providers/property_provider.dart';
import '../../providers/booking_provider.dart';
import '../../providers/subscription_provider.dart';
import '../../providers/notification_provider.dart';
import '../../providers/dashboard_provider.dart';
import '../../widgets/stats_card.dart';
import '../../widgets/loading_shimmer.dart';
import '../../widgets/empty_state.dart';

class HomeContent extends ConsumerStatefulWidget {
  const HomeContent({super.key});

  @override
  ConsumerState<HomeContent> createState() => _HomeContentState();
}

class _HomeContentState extends ConsumerState<HomeContent> {
  Future<void> _loadAll() async {
    await Future.wait([
      ref.read(propertyProvider.notifier).fetchMyProperties(refresh: true),
      ref.read(bookingProvider.notifier).fetchIncomingBookings(),
      ref.read(subscriptionProvider.notifier).fetchCurrentSubscription(),
      ref.read(dashboardProvider.notifier).fetchDashboard(),
      ref.read(notificationProvider.notifier).fetchUnreadCount(),
    ]);
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) _loadAll();
    });
  }

  @override
  Widget build(BuildContext context) {
    final authState = ref.watch(authProvider);
    final propertyState = ref.watch(propertyProvider);
    final bookingState = ref.watch(bookingProvider);
    final subState = ref.watch(subscriptionProvider);
    final dashState = ref.watch(dashboardProvider);
    final user = authState.user;
    final hasError = propertyState.error != null ||
        bookingState.error != null ||
        subState.error != null ||
        dashState.error != null;

    return RefreshIndicator(
      onRefresh: _loadAll,
      child: CustomScrollView(
        slivers: [
          SliverToBoxAdapter(
            child: Container(
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 24),
              decoration: const BoxDecoration(
                gradient: LinearGradient(
                  colors: [AppColors.primary, AppColors.primaryDark],
                  begin: Alignment.topLeft,
                  end: Alignment.bottomRight,
                ),
              ),
              child: SafeArea(
                bottom: false,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        CircleAvatar(
                          radius: 22,
                          backgroundColor: Colors.white.withValues(alpha: 0.2),
                          child: Text(
                            user?.initials ?? 'O',
                            style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 16),
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text('Hello, ${user?.fullName ?? 'Owner'}!',
                                style: const TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w600)),
                              Text(user?.location ?? 'Manage your properties',
                                style: TextStyle(color: Colors.white.withValues(alpha: 0.8), fontSize: 13)),
                            ],
                          ),
                        ),
                        Builder(
                          builder: (context) {
                            final notifState = ref.watch(notificationProvider);
                            final unread = notifState.unreadCount;
                            return IconButton(
                              onPressed: () => context.push('/notifications'),
                              icon: Badge(
                                isLabelVisible: unread > 0,
                                label: Text(unread > 99 ? '99+' : '$unread'),
                                child: const Icon(Icons.notifications_outlined, color: Colors.white),
                              ),
                            );
                          },
                        ),
                      ],
                    ),
                    const SizedBox(height: 20),
                    if (subState.currentSubscription != null)
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                        decoration: BoxDecoration(
                          color: subState.currentSubscription!.isActive
                              ? AppColors.secondary.withValues(alpha: 0.2)
                              : AppColors.warning.withValues(alpha: 0.2),
                          borderRadius: BorderRadius.circular(20),
                        ),
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(
                              subState.currentSubscription!.isActive
                                  ? Icons.verified : Icons.warning_amber,
                              size: 16,
                              color: Colors.white,
                            ),
                            const SizedBox(width: 6),
                            Text(
                              '${subState.currentSubscription!.planName} - ${subState.currentSubscription!.daysRemaining} days left',
                              style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w500),
                            ),
                          ],
                        ),
                      ),
                  ],
                ),
              ),
            ),
          ),
          SliverPadding(
            padding: const EdgeInsets.all(16),
            sliver: SliverToBoxAdapter(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (hasError) ...[
                    _DashboardErrorBanner(onRetry: _loadAll),
                    const SizedBox(height: 12),
                  ],
                  const Text('Overview', style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(child: StatsCard(
                        title: 'Properties', value: '${propertyState.properties.length}',
                        icon: Icons.business, color: AppColors.primary,
                        onTap: () => context.push('/properties'))),
                      const SizedBox(width: 12),
                      Expanded(child: StatsCard(
                        title: 'Bookings', value: '${bookingState.bookings.length}',
                        icon: Icons.calendar_today, color: AppColors.secondary,
                        onTap: () => context.go('/bookings'))),
                    ],
                  ),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(child: StatsCard(
                        title: 'Pending', value: '${bookingState.bookings.where((b) => b.status == 'pending').length}',
                        icon: Icons.pending_actions, color: AppColors.warning)),
                      const SizedBox(width: 12),
                      Expanded(child: StatsCard(
                        title: 'Subscription', value: subState.currentSubscription?.isActive == true ? 'Active' : 'None',
                        icon: Icons.credit_card, color: AppColors.accent)),
                    ],
                  ),
                  const SizedBox(height: 16),
                  Card(
                    clipBehavior: Clip.antiAlias,
                    child: InkWell(
                      onTap: () => context.push('/wallet'),
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                Container(
                                  padding: const EdgeInsets.all(8),
                                  decoration: BoxDecoration(
                                    color: AppColors.secondary.withValues(alpha: 0.1),
                                    borderRadius: BorderRadius.circular(8),
                                  ),
                                  child: const Icon(Icons.account_balance_wallet, color: AppColors.secondary, size: 20),
                                ),
                                const SizedBox(width: 12),
                                const Expanded(
                                  child: Text('Earnings', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                                ),
                                const Icon(Icons.chevron_right, color: AppColors.grey),
                              ],
                            ),
                            const SizedBox(height: 16),
                            Row(
                              children: [
                                Expanded(child: _earningsItem(
                                  'Total Revenue',
                                  '${AppConstants.defaultCurrency}${dashState.totalRevenue.toStringAsFixed(0)}',
                                  AppColors.secondary,
                                )),
                                Expanded(child: _earningsItem(
                                  'Active',
                                  '${dashState.totalBookings - dashState.completedBookings - dashState.pendingBookings}',
                                  AppColors.primary,
                                )),
                                Expanded(child: _earningsItem(
                                  'Completed',
                                  '${dashState.completedBookings}',
                                  AppColors.accent,
                                )),
                              ],
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
          SliverPadding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            sliver: SliverToBoxAdapter(
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  const Text('Recent Bookings', style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                  TextButton(
                    onPressed: () => context.go('/bookings'),
                    child: const Text('View All'),
                  ),
                ],
              ),
            ),
          ),
          if (bookingState.loading && bookingState.bookings.isEmpty)
            const SliverToBoxAdapter(child: LoadingShimmer())
          else if (bookingState.bookings.isEmpty)
            const SliverToBoxAdapter(
              child: EmptyState(
                icon: Icons.calendar_today_outlined,
                title: 'No Bookings Yet',
                subtitle: 'Booking requests from students will appear here',
              ),
            )
          else
            SliverPadding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              sliver: SliverList(
                delegate: SliverChildBuilderDelegate(
                  (context, index) {
                    final booking = bookingState.bookings[index];
                    return Card(
                      margin: const EdgeInsets.only(bottom: 12),
                      child: ListTile(
                        contentPadding: const EdgeInsets.all(12),
                        leading: CircleAvatar(
                          backgroundColor: AppColors.primary.withValues(alpha: 0.1),
                          child: Text(
                            booking.studentName.isNotEmpty ? booking.studentName[0].toUpperCase() : '?',
                            style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.bold),
                          ),
                        ),
                        title: Text(booking.studentName, style: const TextStyle(fontWeight: FontWeight.w600)),
                        subtitle: Text(booking.propertyTitle, style: TextStyle(color: AppColors.grey, fontSize: 13)),
                        trailing: Container(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                          decoration: BoxDecoration(
                            color: booking.status == 'pending'
                                ? AppColors.warning.withValues(alpha: 0.1)
                                : booking.status == 'confirmed'
                                    ? AppColors.secondary.withValues(alpha: 0.1)
                                    : AppColors.grey.withValues(alpha: 0.1),
                            borderRadius: BorderRadius.circular(12),
                          ),
                          child: Text(
                            booking.statusLabel,
                            style: TextStyle(
                              fontSize: 12,
                              fontWeight: FontWeight.w600,
                              color: booking.status == 'pending'
                                  ? AppColors.warning
                                  : booking.status == 'confirmed'
                                      ? AppColors.secondary
                                      : AppColors.grey,
                            ),
                          ),
                        ),
                      ),
                    );
                  },
                  childCount: bookingState.bookings.length.clamp(0, 5),
                ),
              ),
            ),
          const SliverToBoxAdapter(child: SizedBox(height: 100)),
        ],
      ),
    );
  }

  Widget _earningsItem(String label, String value, Color color) {
    return Column(
      children: [
        Text(value, style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold, color: color)),
        const SizedBox(height: 4),
        Text(label, style: TextStyle(color: AppColors.grey, fontSize: 12), textAlign: TextAlign.center),
      ],
    );
  }
}

class _DashboardErrorBanner extends StatelessWidget {
  final Future<void> Function() onRetry;

  const _DashboardErrorBanner({required this.onRetry});

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: AppColors.error.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.error.withValues(alpha: 0.3)),
      ),
      child: Row(
        children: [
          const Icon(Icons.cloud_off_outlined, size: 18, color: AppColors.error),
          const SizedBox(width: 8),
          const Expanded(
            child: Text(
              "Couldn't load your dashboard. Pull down to retry.",
              style: TextStyle(color: AppColors.error, fontSize: 13),
            ),
          ),
          TextButton(
            onPressed: onRetry,
            style: TextButton.styleFrom(foregroundColor: AppColors.error),
            child: const Text('Retry'),
          ),
        ],
      ),
    );
  }
}
