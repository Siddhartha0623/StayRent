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

  // Profile
  static const String updateProfile = '/users/profile.php';
  static const String profilePhoto = '/users/profile-photo.php';
  static const String changePassword = '/users/change-password.php';

  // Properties
  static const String properties = '/properties/list.php';
  static String propertyById(String id) => '/properties/detail.php?id=$id';
  static String updateProperty(String id) => '/properties/update.php?id=$id';
  static String deleteProperty(String id) => '/properties/delete.php?id=$id';
  static const String createProperty = '/properties/create.php';
  static String propertyImages(String id) => '/properties/$id/images';
  static String propertyImage(String id, String imageId) => '/properties/$id/images/$imageId';

  // Rent reminders (per-property owner config)
  static String reminderConfig(int propertyId) => '/reminders/config.php?property_id=$propertyId';
  static const String saveReminderConfig = '/reminders/config.php';

  // Bookings
  static const String bookings = '/bookings/list.php';
  static String bookingById(String id) => '/bookings/detail.php?id=$id';
  static const String approveBooking = '/bookings/approve.php';
  static const String rejectBooking = '/bookings/reject.php';

  // Tenancies & rent
  static const String tenancies = '/tenancies/list.php';
  static String tenancyDetail(int id) => '/tenancies/detail.php?id=$id';
  static String tenancySchedule(int id) => '/rent/schedule.php?tenancy_id=$id';
  static const String completeTenancy = '/tenancies/complete.php';
  static const String reviewExtension = '/extensions/review.php';
  static const String createSettlement = '/settlements/create.php';

  // Reviews
  static const String reviews = '/reviews/owner.php';
  static String propertyReviews(String propertyId) => '/reviews/list.php?property_id=$propertyId';
  static const String replyReview = '/reviews/reply.php';

  // Subscriptions
  static const String subscriptionPlans = '/subscriptions/plans.php';
  static const String subscribe = '/subscriptions/subscribe.php';
  static const String currentSubscription = '/subscriptions/current.php';
  static const String cancelSubscription = '/subscriptions/cancel.php';

  // Payments (server-side order lifecycle)
  static String paymentStatus(String paymentOrderId) => '/payments/status.php?payment_order_id=$paymentOrderId';

  // Messages
  static const String conversations = '/messages/conversations.php';
  static String conversationMessages(String id) => '/messages/list.php?conversation_id=$id';
  static const String sendMessage = '/messages/send.php';

  // Notifications
  static const String notifications = '/notifications/list.php';
  static const String markNotificationsRead = '/notifications/read.php';
  static const String unreadNotifications = '/notifications/unread-count.php';

  // Devices (FCM push)
  static const String deviceToken = '/devices/token.php';

  // Owner Verification
  static const String ownerVerify = '/owner/verify.php';
  static const String verificationStatus = '/owner/verification-status.php';

  // Owner Dashboard
  static const String ownerDashboard = '/owner/dashboard.php';

  // Owner Wallet & Withdrawals
  static const String walletBalance = '/owner-wallet/balance.php';
  static const String walletLedger = '/owner-wallet/ledger.php';
  static const String walletWithdrawals = '/owner-wallet/withdrawals.php';
  static String walletWithdrawalStatus(int id) => '/owner-wallet/withdrawal-status.php?id=$id';
  static const String walletWithdraw = '/owner-wallet/withdraw.php';
  static const String walletCancelWithdrawal = '/owner-wallet/withdrawal-cancel.php';
  static const String walletPayoutAccounts = '/owner-wallet/payout-accounts.php';

  // Health
  static const String health = '/health.php';
}

class AppConstants {
  AppConstants._();

  static const String appName = 'StayRent Owner';
  static const String appNameFull = 'StayRent - Property Owner';
  static const String defaultCurrency = '₹';
}
