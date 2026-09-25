import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../config/theme.dart';
import '../../config/constants.dart';
import '../../providers/service_provider.dart';
import '../../models/service_request.dart';
import '../../utils/formatters.dart';
import '../../widgets/badge_widget.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/loading_shimmer.dart';

class MyServicesScreen extends ConsumerStatefulWidget {
  const MyServicesScreen({super.key});

  @override
  ConsumerState<MyServicesScreen> createState() => _MyServicesScreenState();
}

class _MyServicesScreenState extends ConsumerState<MyServicesScreen>
    with SingleTickerProviderStateMixin {
  late TabController _tabController;

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 3, vsync: this);
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final serviceState = ref.watch(serviceProvider);

    return Scaffold(
      appBar: AppBar(
        title: const Text('My Service Requests'),
        bottom: TabBar(
          controller: _tabController,
          labelColor: AppColors.primary,
          unselectedLabelColor: AppColors.textHintLight,
          indicatorColor: AppColors.primary,
          tabs: const [
            Tab(text: 'Active'),
            Tab(text: 'Completed'),
            Tab(text: 'Cancelled'),
          ],
        ),
      ),
      body: RefreshIndicator(
        onRefresh: () =>
            ref.read(serviceProvider.notifier).fetchServiceRequests(),
        child: TabBarView(
          controller: _tabController,
          children: [
            _buildRequestList(
              serviceState.requests
                  .where((r) =>
                      r.status == 'pending' ||
                      r.status == 'accepted' ||
                      r.status == 'active')
                  .toList(),
              serviceState.isLoadingRequests,
              'active',
            ),
            _buildRequestList(
              serviceState.requests
                  .where((r) => r.status == 'completed')
                  .toList(),
              serviceState.isLoadingRequests,
              'completed',
            ),
            _buildRequestList(
              serviceState.requests
                  .where(
                      (r) => r.status == 'cancelled' || r.status == 'rejected')
                  .toList(),
              serviceState.isLoadingRequests,
              'cancelled',
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildRequestList(
      List<ServiceRequest> requests, bool isLoading, String type) {
    if (isLoading && requests.isEmpty) {
      return ListView.builder(
        itemCount: 3,
        itemBuilder: (_, __) => LoadingShimmer.listItem(),
      );
    }
    if (requests.isEmpty) {
      return EmptyState(
        icon: type == 'active' ? Icons.build : Icons.history,
        title: 'No $type requests',
        message: type == 'active'
            ? 'Your active service requests will appear here'
            : 'Your $type service requests will appear here',
      );
    }
    return ListView.separated(
      padding: const EdgeInsets.all(16),
      itemCount: requests.length,
      separatorBuilder: (_, __) => const SizedBox(height: 12),
      itemBuilder: (context, index) => _buildRequestCard(requests[index]),
    );
  }

  Widget _buildRequestCard(ServiceRequest request) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Theme.of(context).cardTheme.color,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(
          color: Theme.of(context).dividerTheme.color ?? AppColors.borderLight,
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Expanded(
                child: Text(
                  request.providerName,
                  style: Theme.of(context).textTheme.titleSmall,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
              StatusBadge(status: request.status),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            request.categoryName,
            style: const TextStyle(fontSize: 12, color: AppColors.primary),
          ),
          const SizedBox(height: 8),
          Text(
            request.description,
            style: Theme.of(context).textTheme.bodySmall,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              const Icon(Icons.calendar_today,
                  size: 14, color: AppColors.textHintLight),
              const SizedBox(width: 4),
              Text(
                Formatters.formatDate(request.serviceDate),
                style: Theme.of(context).textTheme.bodySmall,
              ),
              if (request.serviceTime != null) ...[
                const SizedBox(width: 12),
                const Icon(Icons.access_time,
                    size: 14, color: AppColors.textHintLight),
                const SizedBox(width: 4),
                Text(Formatters.formatTimeString(request.serviceTime),
                    style: Theme.of(context).textTheme.bodySmall),
              ],
            ],
          ),
          if (request.amount != null) ...[
            const SizedBox(height: 8),
            Text(
              '${AppConstants.defaultCurrency}${request.amount!.round()}',
              style: Theme.of(context).textTheme.titleMedium?.copyWith(
                    color: AppColors.primary,
                    fontWeight: FontWeight.bold,
                  ),
            ),
          ],
        ],
      ),
    );
  }
}
