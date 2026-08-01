import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../config/theme.dart';
import '../../providers/property_provider.dart';
import '../../providers/location_provider.dart';
import '../../providers/favorite_provider.dart';
import '../../providers/notification_provider.dart';
import '../../widgets/property_card.dart';
import '../../widgets/loading_shimmer.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/error_widget.dart';

class HomeContent extends ConsumerStatefulWidget {
  const HomeContent({super.key});

  @override
  ConsumerState<HomeContent> createState() => _HomeContentState();
}

class _HomeContentState extends ConsumerState<HomeContent> {
  final _scrollController = ScrollController();
  final _quickFilters = [
    'All',
    'PG',
    'Hostel',
    'Apartment',
    '1BHK',
    '2BHK',
    'Studio'
  ];
  String _selectedFilter = 'All';

  @override
  void initState() {
    super.initState();
    _scrollController.addListener(_onScroll);
  }

  @override
  void dispose() {
    _scrollController.dispose();
    super.dispose();
  }

  void _onScroll() {
    if (_scrollController.position.pixels >=
        _scrollController.position.maxScrollExtent - 200) {
      ref.read(propertyProvider.notifier).loadMore();
    }
  }

  @override
  Widget build(BuildContext context) {
    final propertyState = ref.watch(propertyProvider);
    final locationState = ref.watch(locationProvider);

    return RefreshIndicator(
      onRefresh: () async {
        await ref
            .read(propertyProvider.notifier)
            .fetchProperties(refresh: true);
        await ref.read(locationProvider.notifier).getCurrentLocation();
      },
      child: CustomScrollView(
        controller: _scrollController,
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          SliverAppBar(
            floating: true,
            snap: true,
            automaticallyImplyLeading: false,
            title: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'StayRent',
                  style: TextStyle(
                    fontSize: 22,
                    fontWeight: FontWeight.bold,
                    color: AppColors.primary,
                  ),
                ),
                const SizedBox(height: 2),
                Row(
                  children: [
                    const Icon(Icons.location_on,
                        size: 14, color: AppColors.secondary),
                    const SizedBox(width: 4),
                    Expanded(
                      child: Text(
                        locationState.currentAddress ??
                            'Finding location...',
                        style: Theme.of(context).textTheme.bodySmall,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  ],
                ),
              ],
            ),
            actions: [
              Builder(
                builder: (context) {
                  final notifState = ref.watch(notificationProvider);
                  final unread = notifState.unreadCount;
                  return IconButton(
                    onPressed: () => context.push('/notifications'),
                    icon: Badge(
                      isLabelVisible: unread > 0,
                      label: Text(unread > 99 ? '99+' : '$unread'),
                      child: const Icon(Icons.notifications_outlined),
                    ),
                  );
                },
              ),
              IconButton(
                icon: const Icon(Icons.favorite_border),
                onPressed: () => context.push('/favorites'),
              ),
              IconButton(
                icon: const Icon(Icons.chat_bubble_outline),
                onPressed: () => context.push('/conversations'),
              ),
            ],
          ),
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
              child: GestureDetector(
                onTap: () => context.push('/search'),
                child: Container(
                  padding: const EdgeInsets.symmetric(
                      horizontal: 16, vertical: 14),
                  decoration: BoxDecoration(
                    color: Theme.of(context).cardTheme.color,
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(
                      color: Theme.of(context).dividerTheme.color ??
                          AppColors.borderLight,
                    ),
                  ),
                  child: Row(
                    children: [
                      const Icon(Icons.search,
                          color: AppColors.textHintLight),
                      const SizedBox(width: 12),
                      Text(
                        'Search properties, PGs, hostels...',
                        style: Theme.of(context)
                            .textTheme
                            .bodyMedium
                            ?.copyWith(color: AppColors.textHintLight),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
          SliverToBoxAdapter(
            child: SizedBox(
              height: 56,
              child: ListView.separated(
                padding:
                    const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                scrollDirection: Axis.horizontal,
                itemCount: _quickFilters.length,
                separatorBuilder: (_, __) => const SizedBox(width: 8),
                itemBuilder: (context, index) {
                  final filter = _quickFilters[index];
                  final isSelected = _selectedFilter == filter;
                  return GestureDetector(
                    onTap: () {
                      setState(() => _selectedFilter = filter);
                      if (filter == 'All') {
                        ref.read(propertyProvider.notifier).clearFilter();
                      } else {
                        ref
                            .read(propertyProvider.notifier)
                            .applyFilter(
                                PropertyFilter(propertyType: filter));
                      }
                    },
                    child: Container(
                      padding: const EdgeInsets.symmetric(
                          horizontal: 16, vertical: 8),
                      decoration: BoxDecoration(
                        color: isSelected
                            ? AppColors.primary
                            : Theme.of(context).cardTheme.color,
                        borderRadius: BorderRadius.circular(20),
                        border: Border.all(
                          color: isSelected
                              ? AppColors.primary
                              : Theme.of(context).dividerTheme.color ??
                                  AppColors.borderLight,
                        ),
                      ),
                      child: Text(
                        filter,
                        style: TextStyle(
                          color: isSelected
                              ? Colors.white
                              : Theme.of(context)
                                  .textTheme
                                  .bodyMedium
                                  ?.color,
                          fontWeight: FontWeight.w500,
                          fontSize: 13,
                        ),
                      ),
                    ),
                  );
                },
              ),
            ),
          ),
          if (propertyState.featuredProperties.isNotEmpty) ...[
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 16, 16, 12),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text('Featured Properties',
                        style: Theme.of(context).textTheme.titleLarge),
                    TextButton(
                      onPressed: () {},
                      child: const Text('See All'),
                    ),
                  ],
                ),
              ),
            ),
            SliverToBoxAdapter(
              child: SizedBox(
                height: 280,
                child: ListView.separated(
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  scrollDirection: Axis.horizontal,
                  itemCount: propertyState.featuredProperties.length,
                  separatorBuilder: (_, __) => const SizedBox(width: 12),
                  itemBuilder: (context, index) {
                    final property =
                        propertyState.featuredProperties[index];
                    final favState = ref.watch(favoriteProvider);
                    return SizedBox(
                      width: 260,
                      child: PropertyCardWidget(
                        property: property,
                        isFavorite: favState.isFavorite(property.id),
                        onFavoriteToggle: () {
                          ref
                              .read(favoriteProvider.notifier)
                              .toggleFavorite(property.id);
                        },
                      ),
                    );
                  },
                ),
              ),
            ),
          ],
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 24, 16, 12),
              child: Text('Nearby Properties',
                  style: Theme.of(context).textTheme.titleLarge),
            ),
          ),
          if (propertyState.isLoading && propertyState.properties.isEmpty)
            SliverList(
              delegate: SliverChildBuilderDelegate(
                (_, __) => Padding(
                  padding:
                      const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
                  child: LoadingShimmer.propertyCard(),
                ),
                childCount: 3,
              ),
            )
          else if (propertyState.error != null &&
              propertyState.properties.isEmpty)
            SliverToBoxAdapter(
              child: ErrorStateWidget(
                message: propertyState.error!,
                onRetry: () => ref
                    .read(propertyProvider.notifier)
                    .fetchProperties(refresh: true),
              ),
            )
          else if (propertyState.properties.isEmpty)
            const SliverToBoxAdapter(
              child: EmptyState(
                icon: Icons.home_work_outlined,
                title: 'No Properties Found',
                message:
                    'No properties near your location. Try adjusting filters.',
              ),
            )
          else
            SliverList(
              delegate: SliverChildBuilderDelegate(
                (context, index) {
                  final property = propertyState.properties[index];
                  final favState = ref.watch(favoriteProvider);
                  return Padding(
                    padding:
                        const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
                    child: PropertyCardWidget(
                      property: property,
                      isFavorite: favState.isFavorite(property.id),
                      onFavoriteToggle: () {
                        ref
                            .read(favoriteProvider.notifier)
                            .toggleFavorite(property.id);
                      },
                    ),
                  );
                },
                childCount: propertyState.properties.length,
              ),
            ),
          if (propertyState.isLoadingMore)
            const SliverToBoxAdapter(
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Center(child: CircularProgressIndicator()),
              ),
            ),
          const SliverToBoxAdapter(child: SizedBox(height: 80)),
        ],
      ),
    );
  }
}
