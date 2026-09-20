class ApiConstants {
  ApiConstants._();

  static const String _emulatorBase = 'http://10.0.2.2:8000/api';
  static const String _localBase = 'http://localhost:8000/api';
  static const String _prodBase = 'https://api.stayrent.com/api';

  static String get baseUrl {
    const env = String.fromEnvironment('API_ENV', defaultValue: 'emulator');
    switch (env) {
      case 'prod':
        return _prodBase;
      case 'local':
        return _localBase;
      default:
        return _emulatorBase;
    }
  }

  /// Public StayRent website root (the landing/home page in the external browser).
  static String get websiteUrl {
    const env = String.fromEnvironment('API_ENV', defaultValue: 'emulator');
    switch (env) {
      case 'prod':
        return 'https://stayrent.com/';
      case 'local':
        return 'http://localhost:8000/';
      default:
        return 'http://10.0.2.2:8000/';
    }
  }

  /// Google Maps keys are supplied per platform at build time — never
  /// hardcoded here.
  ///
  /// Android / iOS mobile apps: pass the platform key via --dart-define, e.g.
  ///   flutter run --dart-define=GOOGLE_MAPS_API_KEY_APP=<android key>
  ///
  /// (web builds read the key from the deployed site config, not from Dart.)
  static const String googleMapsAppKey =
      String.fromEnvironment('GOOGLE_MAPS_API_KEY_APP', defaultValue: '');

  static bool get isGoogleMapsConfigured => googleMapsAppKey.isNotEmpty;

  // Auth
  static const String register = '/auth/register.php';
  static const String login = '/auth/login.php';
  static const String logout = '/auth/logout.php';
  static const String me = '/auth/me.php';
  static const String sendOtp = '/auth/send-otp.php';
  static const String verifyOtp = '/auth/verify-otp.php';
  static const String forgotPassword = '/auth/forgot-password.php';

  // Service Categories
  static const String serviceCategories = '/services/categories.php';

  // Provider
  static const String providerProfile = '/providers/profile.php';
  static const String providerDetail = '/providers/detail.php';
  static const String providerDashboard = '/providers/dashboard.php';
  static const String nearbyProviders = '/providers/nearby.php';

  // Service Requests
  static const String serviceRequests = '/service-requests/list.php';
  static String serviceRequestById(String id) =>
      '/service-requests/detail.php?id=$id';
  static const String createServiceRequest = '/service-requests/create.php';
  static const String acceptRequest = '/service-requests/accept.php';
  static const String completeRequest = '/service-requests/complete.php';
  static const String cancelRequest = '/service-requests/cancel.php';

  // Profile
  static const String updateProfile = '/users/profile.php';
  static const String profilePhoto = '/users/profile-photo.php';
  static const String changePassword = '/users/change-password.php';

  // Messages
  static const String conversations = '/messages/conversations.php';
  static String conversationMessages(String id) =>
      '/messages/list.php?conversation_id=$id';
  static const String sendMessage = '/messages/send.php';

  // Notifications
  static const String notifications = '/notifications/list.php';
  static const String markNotificationsRead = '/notifications/read.php';
  static const String unreadNotifications = '/notifications/unread-count.php';

  // Devices (FCM push)
  static const String deviceToken = '/devices/token.php';

  // Reviews
  static const String reviews = '/providers/detail.php';

  // Wallet
  static const String walletOverview = '/wallet/overview.php';
  static const String walletWithdraw = '/wallet/withdraw.php';
  static const String walletHistory = '/wallet/history.php';
  static const String walletDetail = '/wallet/detail.php';
  static const String walletCancel = '/wallet/cancel.php';

  // Health
  static const String health = '/health.php';
}

class AppConstants {
  AppConstants._();

  static const String appName = 'StayRent Provider';
  static const String defaultCurrency = '₹';
  static const String tokenKey = 'auth_token';
  static const String refreshTokenKey = 'refresh_token';
  static const String userKey = 'user_data';
  static const String onboardingKey = 'onboarding_done';
  static const double commissionRate = 0.10;
  static const int maxServiceImages = 5;
  static const int requestsPageSize = 20;
  static const double defaultServiceRadius = 10.0;
}

class StatusConstants {
  static const String pending = 'pending';
  static const String accepted = 'accepted';
  static const String inProgress = 'in_progress';
  static const String completed = 'completed';
  static const String cancelled = 'cancelled';
  static const String rejected = 'rejected';
}
