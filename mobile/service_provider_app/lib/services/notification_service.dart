import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../config/constants.dart';
import '../models/notification.dart';
import 'api_service.dart';

final notificationServiceProvider = Provider<NotificationService>((ref) {
  return NotificationService(ref.read(apiServiceProvider));
});

class NotificationService {
  final ApiService _api;

  NotificationService(this._api);

  Future<Map<String, dynamic>> getNotifications({int page = 1}) async {
    final response = await _api.get(
      ApiConstants.notifications,
      queryParameters: {'page': page},
    );
    return response.data;
  }

  Future<int> getUnreadCount() async {
    final response = await _api.get(ApiConstants.unreadNotifications);
    final data = response.data;
    if (data is Map<String, dynamic>) {
      final inner = data['data'] ?? data;
      if (inner is Map<String, dynamic>) {
        return inner['unread_count'] ?? 0;
      }
    }
    return 0;
  }

  Future<void> markAsRead(int id) async {
    await _api.post(
      ApiConstants.markNotificationsRead,
      data: {'id': id},
    );
  }

  Future<void> markAllAsRead() async {
    await _api.post(
      ApiConstants.markNotificationsRead,
      data: {'all': true},
    );
  }

  List<AppNotification> parseNotifications(dynamic data) {
    if (data is Map<String, dynamic> && data['items'] is List) {
      return (data['items'] as List)
          .map((json) => AppNotification.fromJson(json))
          .toList();
    }
    if (data is Map<String, dynamic> && data['data'] is Map) {
      final inner = data['data'];
      if (inner['items'] is List) {
        return (inner['items'] as List)
            .map((json) => AppNotification.fromJson(json))
            .toList();
      }
    }
    if (data is List) {
      return data.map((json) => AppNotification.fromJson(json)).toList();
    }
    return [];
  }
}
