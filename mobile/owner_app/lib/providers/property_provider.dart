import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/property.dart';
import '../services/property_service.dart';

class PropertyState {
  final List<Property> properties;
  final bool loading;
  final String? error;
  final int page;
  final bool hasMore;

  PropertyState({
    this.properties = const [],
    this.loading = false,
    this.error,
    this.page = 1,
    this.hasMore = true,
  });

  PropertyState copyWith({
    List<Property>? properties,
    bool? loading,
    String? error,
    int? page,
    bool? hasMore,
  }) {
    return PropertyState(
      properties: properties ?? this.properties,
      loading: loading ?? this.loading,
      error: error,
      page: page ?? this.page,
      hasMore: hasMore ?? this.hasMore,
    );
  }
}

class PropertyNotifier extends StateNotifier<PropertyState> {
  final _service = PropertyService();

  PropertyNotifier() : super(PropertyState());

  Future<void> fetchMyProperties({bool refresh = false}) async {
    if (refresh) {
      state = state.copyWith(page: 1, hasMore: true, properties: []);
    }
    state = state.copyWith(loading: true);
    try {
      final data = await _service.getMyProperties(page: state.page);
      final rawItems = data['items'];
      final propertyList = rawItems is List
          ? rawItems.map((e) => Property.fromJson(Map<String, dynamic>.from(e))).toList()
          : <Property>[];
      final pagination = data['pagination'];
      final paginationMap = pagination is Map ? pagination : <dynamic, dynamic>{};
      final total = (paginationMap['total_items'] ?? data['total'] ?? 0) as int;
      state = state.copyWith(
        properties: [...state.properties, ...propertyList],
        loading: false,
        page: state.page + 1,
        hasMore: state.properties.length + propertyList.length < total,
      );
    } catch (e) {
      state = state.copyWith(loading: false, error: e.toString());
    }
  }

  Future<Property?> getPropertyById(String id) async {
    try {
      return await _service.getPropertyById(id);
    } catch (e) {
      return null;
    }
  }

  Future<int?> createProperty(Map<String, dynamic> data) async {
    try {
      final result = await _service.createProperty(data);
      await fetchMyProperties(refresh: true);
      return result['id'] as int?;
    } catch (e) {
      return null;
    }
  }

  Future<bool> updateProperty(String id, Map<String, dynamic> data) async {
    try {
      await _service.updateProperty(id, data);
      await fetchMyProperties(refresh: true);
      return true;
    } catch (e) {
      return false;
    }
  }

  Future<bool> deleteProperty(String id) async {
    try {
      await _service.deleteProperty(id);
      state = state.copyWith(
        properties: state.properties.where((p) => p.id.toString() != id).toList(),
      );
      return true;
    } catch (e) {
      return false;
    }
  }
}

final propertyProvider = StateNotifierProvider<PropertyNotifier, PropertyState>((ref) {
  return PropertyNotifier();
});
