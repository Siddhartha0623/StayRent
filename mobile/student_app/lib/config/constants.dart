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

  /// Public StayRent website root (no trailing path — the landing/home page).
  /// Strips the trailing `/api` from the API base to derive the site origin.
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

  /// Resolve a possibly-relative API asset path (e.g. `/api/uploads/properties/x.jpg`
  /// or `/uploads/x.jpg`) into an absolute URL that points at the active backend
  /// host. Absolute `http(s)` URLs are returned unchanged.
  ///
  /// The backend returns image paths without a host (see `propertyImageUrl`/
  /// `profile photo storage`), which `CachedNetworkImage` cannot load. Prepending
  /// the base host makes them work, including on the Android emulator (10.0.2.2).
  static String resolveAssetUrl(String? path) {
    if (path == null || path.isEmpty) return '';
    if (path.startsWith('http://') || path.startsWith('https://')) {
      return path;
    }
    final origin = websiteUrl.replaceAll(RegExp(r'/+$'), '');
    if (path.startsWith('/')) return '$origin$path';
    return '$origin/$path';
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

  // Properties
  static const String properties = '/properties/list.php';
  static String propertyById(String id) => '/properties/detail.php?id=$id';
  static const String nearbyProperties = '/properties/nearby.php';
  static const String searchProperties = '/properties/search.php';
  static const String featuredProperties = '/properties/featured.php';
  static const String nearbyPlaces = '/properties/nearby-places.php';

  // Bookings
  static const String bookings = '/bookings/list.php';
  static String bookingById(String id) => '/bookings/detail.php?id=$id';
  static const String createBooking = '/bookings/create.php';
  static const String cancelBooking = '/bookings/cancel.php';
  static const String payBooking = '/bookings/payment.php';

  // Payments (server-side order lifecycle)
  static const String createPaymentOrder = '/payments/create-order.php';
  static const String confirmPayment = '/payments/confirm.php';
  static String paymentStatus(String paymentOrderId) => '/payments/status.php?payment_order_id=$paymentOrderId';

  // Tenancies & rent
  static const String tenancies = '/tenancies/list.php';
  static String tenancyDetail(int tenancyId) => '/tenancies/detail.php?id=$tenancyId';
  static String tenancySchedule(int tenancyId) => '/rent/schedule.php?tenancy_id=$tenancyId';
  static const String createExtension = '/extensions/create.php';

  // Favorites
  static const String favorites = '/favorites/list.php';
  static const String toggleFavorite = '/favorites/toggle.php';
  static String checkFavorite(String propertyId) => '/favorites/check.php?property_id=$propertyId';

  // Messages
  static const String conversations = '/messages/conversations.php';
  static const String conversationCreate = '/messages/create.php';
  static String conversationMessages(String conversationId) => '/messages/list.php?conversation_id=$conversationId';
  static const String sendMessage = '/messages/send.php';

  // Reviews
  static String propertyReviews(String propertyId) => '/reviews/list.php?property_id=$propertyId';
  static const String createReview = '/reviews/create.php';
  static const String serviceReview = '/reviews/service.php';
  static String propertyReviewSummary(String propertyId) => '/reviews/property-summary.php?property_id=$propertyId';

  // Services
  static const String serviceCategories = '/services/categories.php';
  static String serviceProviders(String categoryId) => '/providers/nearby.php?category_id=$categoryId';
  static String serviceProviderById(String id) => '/providers/detail.php?id=$id';
  static const String serviceRequests = '/service-requests/list.php';
  static String serviceRequestById(String id) => '/service-requests/detail.php?id=$id';
  static const String createServiceRequest = '/service-requests/create.php';
  static const String cancelServiceRequest = '/service-requests/cancel.php';

  // Emergency
  static const String emergencyAlert = '/emergency/alert.php';
  static const String emergencyContacts = '/emergency/contacts.php';
  static String emergencyContactById(String id) => '/emergency/contacts.php?id=$id';
  static const String shareLocation = '/emergency/share-location.php';

  // Notifications
  static const String notifications = '/notifications/list.php';
  static const String markNotificationsRead = '/notifications/read.php';
  static const String unreadNotifications = '/notifications/unread-count.php';

  // Devices (FCM push)
  static const String deviceToken = '/devices/token.php';

  // Complaints
  static const String complaints = '/complaints/list.php';
  static const String createComplaint = '/complaints/create.php';

  // Users
  static const String updateProfile = '/users/profile.php';
  static const String profilePhoto = '/users/profile-photo.php';
  static const String changePassword = '/users/change-password.php';

  // Health
  static const String health = '/health.php';
}

class AppConstants {
  AppConstants._();

  static const String appName = 'StayRent';
  static const String appTagline = 'Find Your Perfect Stay';
  static const String defaultCurrency = '₹';
  static const double defaultLat = 28.6139;
  static const double defaultLng = 77.2090;
  static const double defaultRadius = 5.0;
  static const int pageSize = 20;
  static const int maxUploadSizeMB = 5;
  static const List<String> supportedLocales = ['en', 'hi'];
}
