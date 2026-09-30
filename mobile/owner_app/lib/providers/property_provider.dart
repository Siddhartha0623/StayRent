import 'dart:io';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/property.dart';
import '../services/api_service.dart';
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

/// Outcome of a create attempt: either the new property id, or the messages
/// the server returned (keyed by field when it sent field-level errors).
class PropertyCreateResult {
  final int? id;
  final String? message;
  final Map<String, dynamic>? fieldErrors;

  const PropertyCreateResult({this.id, this.message, this.fieldErrors});

  bool get isSuccess => id != null;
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

  /// Creates a property together with its photos, reporting the server's
  /// validation errors (keyed by field) so the form can show them inline.
  Future<PropertyCreateResult> createPropertyWithImages(
    Map<String, dynamic> data,
    List<File> files, {
    required List<String> categories,
  }) async {
    try {
      final result = await _service.createPropertyWithImages(
        data,
        files,
        categories: categories,
      );
      await fetchMyProperties(refresh: true);
      return PropertyCreateResult(id: result['id'] as int?);
    } on ApiException catch (e) {
      return PropertyCreateResult(
        message: e.statusCode == 422 && e.errors != null && e.errors!.isNotEmpty
            ? e.errors!.values.join('\n')
            : e.message,
        fieldErrors: e.errors,
      );
    } catch (e) {
      return PropertyCreateResult(message: 'Failed to create property');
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
