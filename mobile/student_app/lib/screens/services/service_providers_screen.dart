import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:flutter_rating_bar/flutter_rating_bar.dart';
import '../../config/theme.dart';
import '../../providers/service_provider.dart';
import '../../providers/location_provider.dart';
import '../../models/service_provider.dart';
import '../../widgets/avatar_widget.dart';
import '../../widgets/loading_shimmer.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/error_widget.dart';

class ServiceProvidersScreen extends ConsumerStatefulWidget {
  final String categoryId;
  final String categoryName;
  const ServiceProvidersScreen({
    super.key,
    required this.categoryId,
    required this.categoryName,
  });

  @override
  ConsumerState<ServiceProvidersScreen> createState() =>
      _ServiceProvidersScreenState();
}

class _ServiceProvidersScreenState extends ConsumerState<ServiceProvidersScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final loc = ref.read(locationProvider);
      ref.read(serviceProvider.notifier).fetchProviders(
            widget.categoryId,
            lat: loc.latitude,
            lng: loc.longitude,
          );
    });
  }

  @override
  Widget build(BuildContext context) {
    final serviceState = ref.watch(serviceProvider);

    return Scaffold(
      appBar: AppBar(title: Text(widget.categoryName)),
      body: serviceState.isLoadingProviders
          ? ListView.builder(
              itemCount: 5,
              itemBuilder: (_, __) => LoadingShimmer.listItem(),
            )
          : serviceState.error != null
              ? ErrorStateWidget(
                  message: serviceState.error!,
                  onRetry: () {
                    final loc = ref.read(locationProvider);
                    ref.read(serviceProvider.notifier).fetchProviders(
                          widget.categoryId,
                          lat: loc.latitude,
                          lng: loc.longitude,
                        );
                  },
                )
              : serviceState.providers.isEmpty
                  ? const EmptyState(
                      icon: Icons.person_search,
                      title: 'No Providers Found',
                      message: 'No service providers available in this area yet.',
                    )
                  : ListView.separated(
                      padding: const EdgeInsets.all(16),
                      itemCount: serviceState.providers.length,
                      separatorBuilder: (_, __) => const SizedBox(height: 12),
                      itemBuilder: (context, index) =>
                          _buildProviderCard(serviceState.providers[index]),
                    ),
    );
  }

  Widget _buildProviderCard(ServiceProviderModel provider) {
    return GestureDetector(
      onTap: () => context.push('/service-provider/${provider.id}'),
      child: Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: Theme.of(context).cardTheme.color,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(
            color: Theme.of(context).dividerTheme.color ?? AppColors.borderLight,
          ),
        ),
        child: Row(
          children: [
            AvatarWidget(
              imageUrl: provider.photo,
              name: provider.name,
              radius: 28,
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Flexible(
                        child: Text(
                          provider.businessName,
                          style: Theme.of(context).textTheme.titleSmall,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                      if (provider.isVerified) ...[
                        const SizedBox(width: 4),
                        const Icon(Icons.verified, size: 16, color: AppColors.primary),
                      ],
                    ],
                  ),
                  const SizedBox(height: 2),
                  Text(
                    provider.name,
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                  const SizedBox(height: 4),
                  Row(
                    children: [
                      RatingBarIndicator(
                        rating: provider.averageRating,
                        itemCount: 5,
                        itemSize: 14,
                        itemBuilder: (_, __) => const Icon(
                          Icons.star,
                          color: AppColors.accent,
                        ),
                      ),
                      const SizedBox(width: 4),
                      Text(
                        '${provider.averageRating.toStringAsFixed(1)} (${provider.reviewCount})',
                        style: Theme.of(context).textTheme.bodySmall,
                      ),
                    ],
                  ),
                  const SizedBox(height: 2),
                  Row(
                    children: [
                      const Icon(Icons.location_on, size: 14, color: AppColors.textHintLight),
                      const SizedBox(width: 4),
                      Text(
                        '${provider.area}, ${provider.city}',
                        style: Theme.of(context).textTheme.bodySmall,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const Icon(Icons.chevron_right),
          ],
        ),
      ),
    );
  }
}
