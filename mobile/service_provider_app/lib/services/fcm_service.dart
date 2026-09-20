import 'dart:async';
import 'dart:io' show Platform;
import 'package:firebase_messaging/firebase_messaging.dart';
import '../config/constants.dart';
import 'api_service.dart';

/// App identifier used for device_tokens.app (must match the backend whitelist).
const String _fcmApp = 'service_provider';

/// Top-level handler required by FirebaseMessaging.onBackgroundMessage.
/// Runs in a separate isolate; keep it standalone (no UI/API calls).
@pragma('vm:entry-point')
Future<void> fcmBackgroundHandler(RemoteMessage message) async {
  // OS notification tray displays background notifications automatically.
  // In-app state refreshes on next read of the notifications endpoint.
}

/// FCM push notification service (singleton, scoped to the Provider app).
///
/// Complements the in-app `notifications` table: the PHP API still persists
/// notifications in PostgreSQL and the Flutter UI still reads them; FCM only
/// adds device push delivery (foreground refresh + background/terminated taps).
class FcmService {
  // Singleton
  FcmService._();
  static final FcmService instance = FcmService._();

  final FirebaseMessaging _messaging = FirebaseMessaging.instance;
  String? _currentToken;

  /// Invoked on foreground push to refresh in-app notification state.
  Future<void> Function()? onForegroundMessage;

  /// Invoked on notification tap: (type, payloadId).
  void Function(String type, String id)? onMessageTap;

  /// Latest FCM token (null until first fetch).
  String? get currentToken => _currentToken;

  /// Initialise FCM: request permission, fetch/register token, listen.
  Future<void> init() async {
    await _messaging.requestPermission(alert: true, badge: true, sound: true);

    _currentToken = await _messaging.getToken();
    if (_currentToken != null) {
      await _registerTokenWithBackend(_currentToken!);
    }

    _messaging.onTokenRefresh.listen((token) {
      _currentToken = token;
      _registerTokenWithBackend(token);
    });

    FirebaseMessaging.onBackgroundMessage(fcmBackgroundHandler);

    FirebaseMessaging.onMessage.listen((_) {
      onForegroundMessage?.call();
    });

    FirebaseMessaging.onMessageOpenedApp.listen(_handleTap);

    final initial = await _messaging.getInitialMessage();
    if (initial != null) {
      Future.delayed(const Duration(milliseconds: 400), () => _handleTap(initial));
    }
  }

  /// (Re)register the current token with the backend. Safe to call after a
  /// fresh login so the token is bound to the active JWT.
  Future<void> registerToken() async {
    try {
      _currentToken ??= await _messaging.getToken();
      if (_currentToken == null) return;
      await _registerTokenWithBackend(_currentToken!);
    } catch (_) {
      // Best effort — never break login/logout flow.
    }
  }

  /// Remove the device token from the backend (call before logout).
  Future<void> deleteToken() async {
    final token = _currentToken;
    if (token == null) return;
    try {
      await ApiService().delete(
        '${ApiConstants.deviceToken}?token=${Uri.encodeComponent(token)}',
      );
    } catch (_) {}
    _currentToken = null;
  }

  // ─── Internal ────────────────────────────────────────────────

  Future<void> _registerTokenWithBackend(String token) async {
    try {
      await ApiService().post(
        ApiConstants.deviceToken,
        data: {
          'token': token,
          'platform': Platform.isIOS ? 'ios' : 'android',
          'app': _fcmApp,
        },
      );
    } catch (_) {}
  }

  void _handleTap(RemoteMessage message) {
    final data = message.data;
    final type = data['type'] ?? '';
    final id = (data['id']
            ?? data['tenancy_id']
            ?? data['booking_id']
            ?? data['conversation_id']
            ?? '')
        .toString();
    onMessageTap?.call(type, id);
  }
}