import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/notification.dart';
import '../services/notification_service.dart';

enum NotificationStatus { initial, loading, loaded, error }

class NotificationState {
  final NotificationStatus status;
  final List<AppNotification> notifications;
  final int unreadCount;
  final bool hasMore;
  final int page;
  final String? error;

  NotificationState({
    this.status = NotificationStatus.initial,
    this.notifications = const [],
    this.unreadCount = 0,
    this.hasMore = true,
    this.page = 1,
    this.error,
  });

  NotificationState copyWith({
    NotificationStatus? status,
    List<AppNotification>? notifications,
    int? unreadCount,
    bool? hasMore,
    int? page,
    String? error,
  }) {
    return NotificationState(
      status: status ?? this.status,
      notifications: notifications ?? this.notifications,
      unreadCount: unreadCount ?? this.unreadCount,
      hasMore: hasMore ?? this.hasMore,
      page: page ?? this.page,
      error: error,
    );
  }
}

class NotificationNotifier extends StateNotifier<NotificationState> {
  final NotificationService _service;

  NotificationNotifier(this._service) : super(NotificationState());

  Future<void> fetchNotifications({bool refresh = false}) async {
    if (refresh) {
      state = state.copyWith(
        status: NotificationStatus.loading,
        notifications: [],
        page: 1,
        error: null,
      );
    }
    final currentPage = refresh ? 1 : state.page;
    state = state.copyWith(status: NotificationStatus.loading);
    try {
      final data = await _service.getNotifications(page: currentPage);
      final items = _service.parseNotifications(data);
      final pagination = data['pagination'];
      final totalPages = (pagination as Map?)?['total_pages'] ?? currentPage;
      final updated = refresh ? items : [...state.notifications, ...items];
      state = state.copyWith(
        status: NotificationStatus.loaded,
        notifications: updated,
        hasMore: currentPage < (totalPages ?? currentPage),
        page: currentPage + 1,
      );
    } catch (e) {
      state = state.copyWith(
        status: NotificationStatus.error,
        error: e.toString(),
      );
    }
  }

  Future<void> loadMore() async {
    if (state.status == NotificationStatus.loading || !state.hasMore) return;
    await fetchNotifications();
  }

  Future<void> refresh() async {
    await fetchNotifications(refresh: true);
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
  return NotificationNotifier(ref.read(notificationServiceProvider));
});
