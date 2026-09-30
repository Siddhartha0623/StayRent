import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/notification.dart';
import '../services/notification_service.dart';

class NotificationState {
  final List<AppNotification> notifications;
  final int unreadCount;
  final bool isLoading;
  final bool hasMore;
  final int page;
  final String? error;

  NotificationState({
    this.notifications = const [],
    this.unreadCount = 0,
    this.isLoading = false,
    this.hasMore = true,
    this.page = 1,
    this.error,
  });

  NotificationState copyWith({
    List<AppNotification>? notifications,
    int? unreadCount,
    bool? isLoading,
    bool? hasMore,
    int? page,
    String? error,
    bool clearError = false,
  }) {
    return NotificationState(
      notifications: notifications ?? this.notifications,
      unreadCount: unreadCount ?? this.unreadCount,
      isLoading: isLoading ?? this.isLoading,
      hasMore: hasMore ?? this.hasMore,
      page: page ?? this.page,
      error: clearError ? null : (error ?? this.error),
    );
  }
}

class NotificationNotifier extends StateNotifier<NotificationState> {
  final NotificationService _service = NotificationService();

  NotificationNotifier() : super(NotificationState());

  Future<void> fetchNotifications() async {
    state = state.copyWith(isLoading: true, clearError: true, page: 1);
    try {
      final data = await _service.getNotifications(page: 1);
      final items = _service.parseNotifications(data);
      final pagination = data['pagination'];
      final totalPages = (pagination as Map?)?['total_pages'] ?? 1;
      state = state.copyWith(
        notifications: items,
        isLoading: false,
        hasMore: state.page < (totalPages ?? 1),
        page: 1,
      );
    } catch (e) {
      state = state.copyWith(isLoading: false, error: e.toString());
    }
  }

  Future<void> loadMore() async {
    if (state.isLoading || !state.hasMore) return;
    final nextPage = state.page + 1;
    state = state.copyWith(isLoading: true);
    try {
      final data = await _service.getNotifications(page: nextPage);
      final items = _service.parseNotifications(data);
      final pagination = data['pagination'];
      final totalPages = (pagination as Map?)?['total_pages'] ?? nextPage;
      state = state.copyWith(
        notifications: [...state.notifications, ...items],
        isLoading: false,
        hasMore: nextPage < (totalPages ?? nextPage),
        page: nextPage,
      );
    } catch (e) {
      state = state.copyWith(isLoading: false, error: e.toString());
    }
  }

  Future<void> refresh() async {
    await Future.wait([fetchNotifications(), fetchUnreadCount()]);
  }

  Future<void> markAsRead(int id) async {
    try {
      await _service.markAsRead(id);
      state = state.copyWith(
        notifications: state.notifications.map((n) =>
          n.id == id ? n.copyWith(isRead: true) : n
        ).toList(),
        unreadCount: state.unreadCount > 0 ? state.unreadCount - 1 : 0,
      );
    } catch (e) {
      state = state.copyWith(error: e.toString());
    }
  }

  Future<void> markAllAsRead() async {
    try {
      await _service.markAllAsRead();
      state = state.copyWith(
        notifications: state.notifications.map((n) => n.copyWith(isRead: true)).toList(),
        unreadCount: 0,
      );
    } catch (e) {
      state = state.copyWith(error: e.toString());
    }
  }

  Future<void> fetchUnreadCount() async {
    try {
      final count = await _service.getUnreadCount();
      state = state.copyWith(unreadCount: count);
    } catch (_) {}
  }
}

final notificationProvider = StateNotifierProvider<NotificationNotifier, NotificationState>((ref) {
  return NotificationNotifier();
});
