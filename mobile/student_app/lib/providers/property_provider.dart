import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/property.dart';
import '../services/property_service.dart';

class PropertyFilter {
  final double? minPrice;
  final double? maxPrice;
  final String? roomType;
  final String? propertyType;
  final List<String>? amenities;
  final String? city;
  final String? sortBy;

  const PropertyFilter({
    this.minPrice,
    this.maxPrice,
    this.roomType,
    this.propertyType,
    this.amenities,
    this.city,
    this.sortBy,
  });

  PropertyFilter copyWith({
    double? minPrice,
    double? maxPrice,
    String? roomType,
    String? propertyType,
    List<String>? amenities,
    String? city,
    String? sortBy,
    bool clearRoomType = false,
    bool clearPropertyType = false,
    bool clearCity = false,
    bool clearSortBy = false,
    bool clearAmenities = false,
    bool clearPrice = false,
  }) {
    return PropertyFilter(
      minPrice: clearPrice ? null : (minPrice ?? this.minPrice),
      maxPrice: clearPrice ? null : (maxPrice ?? this.maxPrice),
      roomType: clearRoomType ? null : (roomType ?? this.roomType),
      propertyType: clearPropertyType ? null : (propertyType ?? this.propertyType),
      amenities: clearAmenities ? null : (amenities ?? this.amenities),
      city: clearCity ? null : (city ?? this.city),
      sortBy: clearSortBy ? null : (sortBy ?? this.sortBy),
    );
  }

  Map<String, dynamic> toQueryParams() {
    final params = <String, dynamic>{};
    if (minPrice != null) params['min_price'] = minPrice;
    if (maxPrice != null) params['max_price'] = maxPrice;
    if (roomType != null) params['room_type'] = roomType;
    if (propertyType != null) params['property_type'] = propertyType;
    if (amenities != null && amenities!.isNotEmpty) params['amenities'] = amenities!.join(',');
    if (city != null) params['city'] = city;
    if (sortBy != null) params['sort'] = sortBy;
    return params;
  }
}

class PropertiesState {
  final List<Property> properties;
  final List<Property> featuredProperties;
  final bool isLoading;
  final bool isLoadingMore;
  final bool isSearching;
  final String? error;
  final int currentPage;
  final bool hasMore;
  final int totalItems;
  final PropertyFilter filter;
  final String? searchQuery;

  PropertiesState({
    this.properties = const [],
    this.featuredProperties = const [],
    this.isLoading = false,
    this.isLoadingMore = false,
    this.isSearching = false,
    this.error,
    this.currentPage = 1,
    this.hasMore = true,
    this.totalItems = 0,
    this.filter = const PropertyFilter(),
    this.searchQuery,
  });

  PropertiesState copyWith({
    List<Property>? properties,
    List<Property>? featuredProperties,
    bool? isLoading,
    bool? isLoadingMore,
    bool? isSearching,
    String? error,
    int? currentPage,
    bool? hasMore,
    int? totalItems,
    PropertyFilter? filter,
    String? searchQuery,
    bool clearError = false,
    bool clearSearchQuery = false,
  }) {
    return PropertiesState(
      properties: properties ?? this.properties,
      featuredProperties: featuredProperties ?? this.featuredProperties,
      isLoading: isLoading ?? this.isLoading,
      isLoadingMore: isLoadingMore ?? this.isLoadingMore,
      isSearching: isSearching ?? this.isSearching,
      error: clearError ? null : (error ?? this.error),
      currentPage: currentPage ?? this.currentPage,
      hasMore: hasMore ?? this.hasMore,
      totalItems: totalItems ?? this.totalItems,
      filter: filter ?? this.filter,
      searchQuery: clearSearchQuery ? null : (searchQuery ?? this.searchQuery),
    );
  }
}

class PropertyNotifier extends StateNotifier<PropertiesState> {
  final PropertyService _service = PropertyService();

  PropertyNotifier() : super(PropertiesState()) {
    fetchProperties();
    fetchFeatured();
  }

  Future<void> fetchProperties({bool refresh = false}) async {
    if (refresh) {
      state = state.copyWith(
        isLoading: true,
        currentPage: 1,
        hasMore: true,
        clearError: true,
      );
    } else if (state.isLoading) {
      return;
    } else {
      state = state.copyWith(isLoading: true, clearError: true);
    }

    try {
      final result = await _service.getProperties(
        filters: state.filter.toQueryParams(),
        page: state.currentPage,
      );
      state = state.copyWith(
        properties: refresh ? result.data : [...state.properties, ...result.data],
        isLoading: false,
        hasMore: result.hasNext,
        totalItems: result.totalItems,
        currentPage: result.currentPage,
      );
    } catch (e) {
      state = state.copyWith(
        isLoading: false,
        error: e.toString(),
      );
    }
  }

  Future<void> loadMore() async {
    if (state.isLoadingMore || !state.hasMore) return;
    state = state.copyWith(isLoadingMore: true);

    try {
      final nextPage = state.currentPage + 1;
      final result = await _service.getProperties(
        filters: state.filter.toQueryParams(),
        page: nextPage,
      );
      state = state.copyWith(
        properties: [...state.properties, ...result.data],
        isLoadingMore: false,
        hasMore: result.hasNext,
        currentPage: nextPage,
      );
    } catch (e) {
      state = state.copyWith(isLoadingMore: false);
    }
  }

  Future<void> fetchFeatured() async {
    try {
      final result = await _service.getFeaturedProperties();
      state = state.copyWith(featuredProperties: result);
    } catch (_) {}
  }

  Future<void> search(String query) async {
    if (query.isEmpty) {
      state = state.copyWith(
        clearSearchQuery: true,
        isSearching: false,
      );
      await fetchProperties(refresh: true);
      return;
    }

    state = state.copyWith(
      searchQuery: query,
      isSearching: true,
      isLoading: true,
      clearError: true,
    );

    try {
      final result = await _service.searchProperties(
        query: query,
        filters: state.filter.toQueryParams(),
      );
      state = state.copyWith(
        properties: result.data,
        isLoading: false,
        isSearching: true,
        hasMore: result.hasNext,
        totalItems: result.totalItems,
        currentPage: result.currentPage,
      );
    } catch (e) {
      state = state.copyWith(
        isLoading: false,
        error: e.toString(),
      );
    }
  }

  void applyFilter(PropertyFilter filter) {
    state = state.copyWith(filter: filter);
    fetchProperties(refresh: true);
  }

  void clearFilter() {
    state = state.copyWith(
      filter: const PropertyFilter(),
      clearSearchQuery: true,
    );
    fetchProperties(refresh: true);
  }

  void clearError() {
    state = state.copyWith(clearError: true);
  }
}

final propertyProvider = StateNotifierProvider<PropertyNotifier, PropertiesState>((ref) {
  return PropertyNotifier();
});
