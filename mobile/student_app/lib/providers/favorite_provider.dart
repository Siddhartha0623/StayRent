import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/favorite.dart';
import '../services/favorite_service.dart';

class FavoritesState {
  final List<Favorite> favorites;
  final Set<String> favoriteIds;
  final bool isLoading;
  final String? error;

  FavoritesState({
    this.favorites = const [],
    this.favoriteIds = const {},
    this.isLoading = false,
    this.error,
  });

  FavoritesState copyWith({
    List<Favorite>? favorites,
    Set<String>? favoriteIds,
    bool? isLoading,
    String? error,
    bool clearError = false,
  }) {
    return FavoritesState(
      favorites: favorites ?? this.favorites,
      favoriteIds: favoriteIds ?? this.favoriteIds,
      isLoading: isLoading ?? this.isLoading,
      error: clearError ? null : (error ?? this.error),
    );
  }

  bool isFavorite(String id) => favoriteIds.contains(id);
}

class FavoriteNotifier extends StateNotifier<FavoritesState> {
  final FavoriteService _service = FavoriteService();

  FavoriteNotifier() : super(FavoritesState()) {
    fetchFavorites();
  }

  Future<void> fetchFavorites() async {
    state = state.copyWith(isLoading: true, clearError: true);
    try {
      final favs = await _service.getFavorites();
      final ids = favs.map((f) => f.propertyId).toSet();
      state = state.copyWith(
        favorites: favs,
        favoriteIds: ids,
        isLoading: false,
      );
    } catch (e) {
      state = state.copyWith(
        isLoading: false,
        error: e.toString(),
      );
    }
  }

  Future<void> toggleFavorite(String propertyId) async {
    final wasFavorite = state.isFavorite(propertyId);

    if (wasFavorite) {
      state = state.copyWith(
        favorites: state.favorites.where((p) => p.propertyId != propertyId).toList(),
        favoriteIds: {...state.favoriteIds}..remove(propertyId),
      );
      try {
        await _service.removeFavorite(propertyId);
      } catch (e) {
        state = state.copyWith(
          favorites: state.favorites.toList(),
          favoriteIds: {...state.favoriteIds},
          error: 'Failed to remove favorite',
        );
        fetchFavorites();
      }
    } else {
      state = state.copyWith(
        favoriteIds: {...state.favoriteIds, propertyId},
      );
      try {
        await _service.addFavorite(propertyId);
      } catch (e) {
        state = state.copyWith(
          favoriteIds: {...state.favoriteIds}..remove(propertyId),
          error: 'Failed to add favorite',
        );
      }
    }
  }

  bool isFavorite(String id) => state.isFavorite(id);
}

final favoriteProvider = StateNotifierProvider<FavoriteNotifier, FavoritesState>((ref) {
  return FavoriteNotifier();
});
