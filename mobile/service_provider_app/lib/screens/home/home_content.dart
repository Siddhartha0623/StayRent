import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:pull_to_refresh/pull_to_refresh.dart';
import '../../config/theme.dart';
import '../../providers/auth_provider.dart';
import '../../providers/service_request_provider.dart';
import '../../providers/earnings_provider.dart';
import '../../providers/availability_provider.dart';
import '../../providers/notification_provider.dart';
import '../../utils/formatters.dart';
import '../../widgets/stats_card.dart';
import '../../widgets/loading_shimmer.dart';
import '../../widgets/empty_state.dart';
import 'request_card.dart';

class HomeContent extends ConsumerStatefulWidget {
  const HomeContent({super.key});

  @override
  ConsumerState<HomeContent> createState() => _HomeContentState();
}

class _HomeContentState extends ConsumerState<HomeContent> {
  final RefreshController _refreshController =
      RefreshController(initialRefresh: false);

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadData());
  }

  void _loadData() {
    ref.read(serviceRequestProvider.notifier).fetchMy(status: 'pending');
    ref.read(serviceRequestProvider.notifier).fetchMy(status: 'accepted');
    ref.read(serviceRequestProvider.notifier).fetchMy(status: 'completed');
    ref.read(earningsProvider.notifier).fetchSummary();
    ref.read(availabilityProvider.notifier).loadProfile();
  }

  void _onRefresh() async {
    _loadData();
    await Future.delayed(const Duration(seconds: 1));
    _refreshController.refreshCompleted();
  }

  @override
  void dispose() {
    _refreshController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final authState = ref.watch(authProvider);
    final requestsState = ref.watch(serviceRequestProvider);
    final earningsState = ref.watch(earningsProvider);
    final availabilityState = ref.watch(availabilityProvider);

    final user = authState.user;

    return Scaffold(
      backgroundColor: AppColors.background,
      body: SafeArea(
        child: SmartRefresher(
          controller: _refreshController,
          onRefresh: _onRefresh,
          header: const ClassicHeader(
            completeText: 'Refreshed',
            idleText: 'Pull to refresh',
            refreshingText: 'Refreshing...',
            releaseText: 'Release to refresh',
          ),
          child: SingleChildScrollView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const SizedBox(height: 16),
                _buildWelcomeBanner(user?.firstName ?? 'Provider'),
                const SizedBox(height: 20),
                _buildAvailabilityToggle(availabilityState),
                const SizedBox(height: 20),
                _buildStatsGrid(earningsState, requestsState),
                const SizedBox(height: 24),
                _buildSectionHeader('Pending Requests', () {
                  context.push('/service-requests');
                }),
                const SizedBox(height: 12),
                _buildPendingRequests(requestsState),
                const SizedBox(height: 24),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildWelcomeBanner(String name) {
    final hour = DateTime.now().hour;
    String greeting;
    if (hour < 12) {
      greeting = 'Good Morning';
    } else if (hour < 17) {
      greeting = 'Good Afternoon';
    } else {
      greeting = 'Good Evening';
    }

    final notifState = ref.watch(notificationProvider);
    final unread = notifState.unreadCount;

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          colors: [AppColors.primary, AppColors.primaryDark],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      '$greeting,',
                      style: GoogleFonts.poppins(
                        fontSize: 14,
                        color: Colors.white.withValues(alpha: 0.8),
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      name,
                      style: GoogleFonts.poppins(
                        fontSize: 22,
                        fontWeight: FontWeight.bold,
                        color: Colors.white,
                      ),
                    ),
                  ],
                ),
              ),
              Builder(
                builder: (context) {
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
          const SizedBox(height: 8),
          Text(
            'Manage your services and track your earnings',
            style: GoogleFonts.poppins(
              fontSize: 13,
              color: Colors.white.withValues(alpha: 0.7),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildAvailabilityToggle(dynamic availabilityState) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(12),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.05),
            blurRadius: 10,
            offset: const Offset(0, 2),
          ),
        ],
      ),
      child: Row(
        children: [
          Container(
            width: 12,
            height: 12,
            decoration: BoxDecoration(
              color: availabilityState.isAvailable
                  ? AppColors.success
                  : AppColors.error,
              shape: BoxShape.circle,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  availabilityState.isAvailable
                      ? 'You are Online'
                      : 'You are Offline',
                  style: GoogleFonts.poppins(
                    fontWeight: FontWeight.w600,
                    fontSize: 14,
                    color: AppColors.textPrimary,
                  ),
                ),
                Text(
                  availabilityState.isAvailable
                      ? 'You can receive new service requests'
                      : 'You won\'t receive new requests',
                  style: GoogleFonts.poppins(
                    fontSize: 12,
                    color: AppColors.textSecondary,
                  ),
                ),
              ],
            ),
          ),
          Switch(
            value: availabilityState.isAvailable,
            onChanged: (_) {
              ref.read(availabilityProvider.notifier).toggleAvailability();
            },
            activeColor: AppColors.success,
          ),
        ],
      ),
    );
  }

  Widget _buildStatsGrid(earningsState, requestsState) {
    final pendingCount = requestsState.myRequests
        .where((r) => r.status == 'pending')
        .length;
    final activeCount = requestsState.myRequests
        .where((r) => r.status == 'accepted' || r.status == 'in_progress')
        .length;
    final completedToday = requestsState.myRequests
        .where((r) =>
            r.status == 'completed' &&
            r.completedAt != null &&
            r.completedAt!.day == DateTime.now().day)
        .length;

    return GridView.count(
      crossAxisCount: 2,
      crossAxisSpacing: 12,
      mainAxisSpacing: 12,
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      childAspectRatio: 1.4,
      children: [
        StatsCard(
          title: 'Pending',
          value: '$pendingCount',
          icon: Icons.pending_actions,
          color: AppColors.pending,
          onTap: () => context.push('/service-requests'),
        ),
        StatsCard(
          title: 'Active Jobs',
          value: '$activeCount',
          icon: Icons.work_outline,
          color: AppColors.accepted,
          onTap: () => context.push('/service-requests'),
        ),
        StatsCard(
          title: 'Today',
          value: '$completedToday',
          icon: Icons.check_circle_outline,
          color: AppColors.completed,
          onTap: () => context.push('/service-requests'),
        ),
        StatsCard(
          title: 'Earnings',
          value: formatCurrency(earningsState.summary.thisMonth),
          icon: Icons.account_balance_wallet_outlined,
          color: AppColors.secondary,
          onTap: () => context.go('/earnings'),
        ),
      ],
    );
  }

  Widget _buildSectionHeader(String title, VoidCallback onSeeAll) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Text(
          title,
          style: GoogleFonts.poppins(
            fontSize: 18,
            fontWeight: FontWeight.w600,
            color: AppColors.textPrimary,
          ),
        ),
        TextButton(
          onPressed: onSeeAll,
          child: Text(
            'See All',
            style: GoogleFonts.poppins(
              color: AppColors.primary,
              fontWeight: FontWeight.w500,
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildPendingRequests(requestsState) {
    if (requestsState.status == RequestsStatus.loading) {
      return const LoadingShimmer(height: 120, count: 3);
    }

    final pendingRequests = requestsState.myRequests
        .where((r) => r.status == 'pending')
        .toList();

    if (pendingRequests.isEmpty) {
      return const EmptyState(
        icon: Icons.inbox_outlined,
        title: 'No pending requests',
        subtitle: 'New service requests will appear here',
      );
    }

    return ListView.separated(
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      itemCount: pendingRequests.length.clamp(0, 5),
      separatorBuilder: (_, __) => const SizedBox(height: 8),
      itemBuilder: (context, index) {
        return RequestCard(
          request: pendingRequests[index],
          onTap: () => context.push('/service-request/${pendingRequests[index].id}'),
        );
      },
    );
  }
}
