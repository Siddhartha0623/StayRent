import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../config/theme.dart';
import '../../providers/property_provider.dart';
import '../../providers/favorite_provider.dart';
import '../../widgets/custom_text_field.dart';
import '../../widgets/property_card.dart';
import '../../widgets/loading_shimmer.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/error_widget.dart';

class SearchScreen extends ConsumerStatefulWidget {
  const SearchScreen({super.key});

  @override
  ConsumerState<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends ConsumerState<SearchScreen> {
  final _searchController = TextEditingController();
  final _focusNode = FocusNode();
  bool _showFilters = false;
  RangeValues _priceRange = const RangeValues(0, 50000);
  String? _selectedRoomType;
  String? _selectedPropertyType;
  String _sortBy = 'nearest';

  @override
  void dispose() {
    _searchController.dispose();
    _focusNode.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final propertyState = ref.watch(propertyProvider);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Search'),
        automaticallyImplyLeading: false,
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 0),
            child: Row(
              children: [
                Expanded(
                  child: CustomTextField(
                    controller: _searchController,
                    label: '',
                    hintText: 'Search by name, area, city...',
                    prefixIcon: Icons.search,
                    textInputAction: TextInputAction.search,
                    onFieldSubmitted: (v) =>
                        ref.read(propertyProvider.notifier).search(v),
                    suffixIcon: _searchController.text.isNotEmpty
                        ? IconButton(
                            icon: const Icon(Icons.clear, size: 20),
                            onPressed: () {
                              _searchController.clear();
                              ref.read(propertyProvider.notifier).search('');
                            },
                          )
                        : null,
                  ),
                ),
                const SizedBox(width: 8),
                IconButton(
                  onPressed: () => setState(() => _showFilters = !_showFilters),
                  icon: Icon(
                    Icons.tune,
                    color: _showFilters ? AppColors.primary : null,
                  ),
                ),
              ],
            ),
          ),
          if (_showFilters) _buildFilterPanel(),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
            child: Row(
              children: [
                Text(
                  '${propertyState.totalItems} properties found',
                  style: Theme.of(context).textTheme.bodySmall,
                ),
                const Spacer(),
                DropdownButton<String>(
                  value: _sortBy,
                  underline: const SizedBox(),
                  isDense: true,
                  items: const [
                    DropdownMenuItem(value: 'nearest', child: Text('Nearest')),
                    DropdownMenuItem(value: 'price_low', child: Text('Price: Low to High')),
                    DropdownMenuItem(value: 'price_high', child: Text('Price: High to Low')),
                    DropdownMenuItem(value: 'newest', child: Text('Newest')),
                    DropdownMenuItem(value: 'rating', child: Text('Top Rated')),
                  ],
                  onChanged: (v) {
                    if (v != null) {
                      setState(() => _sortBy = v);
                      ref.read(propertyProvider.notifier).applyFilter(
                            PropertyFilter(sortBy: v),
                          );
                    }
                  },
                ),
              ],
            ),
          ),
          Expanded(
            child: _buildResults(propertyState),
          ),
        ],
      ),
    );
  }

  Widget _buildFilterPanel() {
    return Container(
      padding: const EdgeInsets.all(16),
      margin: const EdgeInsets.fromLTRB(16, 8, 16, 0),
      decoration: BoxDecoration(
        color: Theme.of(context).cardTheme.color,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: Theme.of(context).dividerTheme.color ?? AppColors.borderLight),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text('Filters', style: Theme.of(context).textTheme.titleMedium),
              TextButton(
                onPressed: () {
                  setState(() {
                    _priceRange = const RangeValues(0, 50000);
                    _selectedRoomType = null;
                    _selectedPropertyType = null;
                  });
                  ref.read(propertyProvider.notifier).clearFilter();
                },
                child: const Text('Clear All'),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Text('Price Range', style: Theme.of(context).textTheme.titleSmall),
          RangeSlider(
            values: _priceRange,
            min: 0,
            max: 50000,
            divisions: 50,
            labels: RangeLabels(
              '₹${_priceRange.start.round()}',
              '₹${_priceRange.end.round()}',
            ),
            onChanged: (v) => setState(() => _priceRange = v),
            onChangeEnd: (v) {
              ref.read(propertyProvider.notifier).applyFilter(
                    PropertyFilter(minPrice: v.start, maxPrice: v.end),
                  );
            },
          ),
          const SizedBox(height: 8),
          Text('Room Type', style: Theme.of(context).textTheme.titleSmall),
          const SizedBox(height: 8),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: ['Single', 'Double', 'Triple', 'Shared', 'Studio']
                .map((type) => ChoiceChip(
                      label: Text(type),
                      selected: _selectedRoomType == type,
                      onSelected: (selected) {
                        setState(() {
                          _selectedRoomType = selected ? type : null;
                        });
                        ref.read(propertyProvider.notifier).applyFilter(
                              PropertyFilter(
                                roomType: selected ? type : null,
                              ),
                            );
                      },
                    ))
                .toList(),
          ),
          const SizedBox(height: 12),
          Text('Property Type', style: Theme.of(context).textTheme.titleSmall),
          const SizedBox(height: 8),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: ['PG', 'Hostel', 'Apartment', 'House', 'Room']
                .map((type) => ChoiceChip(
                      label: Text(type),
                      selected: _selectedPropertyType == type,
                      onSelected: (selected) {
                        setState(() {
                          _selectedPropertyType = selected ? type : null;
                        });
                        ref.read(propertyProvider.notifier).applyFilter(
                              PropertyFilter(
                                propertyType: selected ? type : null,
                              ),
                            );
                      },
                    ))
                .toList(),
          ),
        ],
      ),
    );
  }

  Widget _buildResults(PropertiesState state) {
    if (state.isLoading && state.properties.isEmpty) {
      return ListView.builder(
        padding: const EdgeInsets.symmetric(horizontal: 16),
        itemCount: 5,
        itemBuilder: (_, __) => Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: LoadingShimmer.propertyCard(),
        ),
      );
    }

    if (state.error != null && state.properties.isEmpty) {
      return ErrorStateWidget(
        message: state.error!,
        onRetry: () =>
            ref.read(propertyProvider.notifier).fetchProperties(refresh: true),
      );
    }

    if (state.properties.isEmpty) {
      return const EmptyState(
        icon: Icons.search_off,
        title: 'No Results Found',
        message: 'Try different search terms or adjust your filters.',
      );
    }

    return ListView.separated(
      padding: const EdgeInsets.symmetric(horizontal: 16),
      itemCount: state.properties.length,
      separatorBuilder: (_, __) => const SizedBox(height: 12),
      itemBuilder: (context, index) {
        final property = state.properties[index];
        final favState = ref.watch(favoriteProvider);
        return PropertyCardWidget(
          property: property,
          isFavorite: favState.isFavorite(property.id),
          onFavoriteToggle: () {
            ref.read(favoriteProvider.notifier).toggleFavorite(property.id);
          },
        );
      },
    );
  }
}
