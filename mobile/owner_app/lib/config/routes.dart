import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../utils/storage.dart';

import '../screens/splash/splash_screen.dart';
import '../screens/auth/login_screen.dart';
import '../screens/auth/signup_screen.dart';
import '../screens/auth/forgot_password_screen.dart';
import '../screens/auth/otp_verification_screen.dart';
import '../screens/home/home_screen.dart';
import '../screens/home/home_content.dart';
import '../screens/property/property_list_screen.dart';
import '../screens/property/add_property_screen.dart';
import '../screens/property/property_detail_screen.dart';
import '../screens/property/edit_property_screen.dart';
import '../screens/bookings/bookings_screen.dart';
import '../screens/bookings/booking_detail_screen.dart';
import '../screens/reviews/reviews_screen.dart';
import '../screens/subscription/subscription_screen.dart';
import '../screens/verification/verification_screen.dart';
import '../screens/messages/conversations_screen.dart';
import '../screens/messages/chat_screen.dart';
import '../screens/profile/profile_screen.dart';
import '../screens/profile/edit_profile_screen.dart';
import '../screens/notifications/notifications_screen.dart';
import '../screens/help/help_support_screen.dart';
import '../screens/tenancy/tenancies_screen.dart';
import '../screens/tenancy/tenancy_detail_screen.dart';
import '../screens/wallet/wallet_screen.dart';
import '../screens/wallet/withdraw_screen.dart';
import '../screens/wallet/payout_accounts_screen.dart';

final GlobalKey<NavigatorState> _rootNavigatorKey = GlobalKey<NavigatorState>();
final GlobalKey<NavigatorState> _shellNavigatorKey = GlobalKey<NavigatorState>();

/// Single source of truth for the owner navigation graph. Exposed so the
/// route table itself can be exercised in tests.
List<RouteBase> buildAppRoutes() {
  return [
      GoRoute(path: '/', builder: (context, state) => const SplashScreen()),
      GoRoute(path: '/login', builder: (context, state) => const LoginScreen()),
      GoRoute(path: '/signup', builder: (context, state) => const SignupScreen()),
      GoRoute(path: '/forgot-password', builder: (context, state) => const ForgotPasswordScreen()),
      GoRoute(
        path: '/verify-otp',
        builder: (context, state) {
          final phone = state.uri.queryParameters['phone'] ?? '';
          return OtpVerificationScreen(phone: phone);
        },
      ),
      ShellRoute(
        navigatorKey: _shellNavigatorKey,
        builder: (context, state, child) => HomeScreen(child: child),
        routes: [
          GoRoute(path: '/home', builder: (context, state) => const HomeContent()),
          GoRoute(path: '/properties', builder: (context, state) => const PropertyListScreen()),
          GoRoute(path: '/bookings', builder: (context, state) => const BookingsScreen()),
          GoRoute(path: '/tenancies', builder: (context, state) => const TenanciesScreen()),
          GoRoute(path: '/messages', builder: (context, state) => const ConversationsScreen()),
          GoRoute(path: '/profile-tab', builder: (context, state) => const ProfileScreen()),
        ],
      ),
      GoRoute(path: '/add-property', builder: (context, state) => const AddPropertyScreen()),
      GoRoute(path: '/property/:id', builder: (context, state) => PropertyDetailScreen(id: state.pathParameters['id']!)),
      GoRoute(path: '/edit-property/:id', builder: (context, state) => EditPropertyScreen(id: state.pathParameters['id']!)),
      GoRoute(path: '/booking/:id', builder: (context, state) => BookingDetailScreen(id: state.pathParameters['id']!)),
      GoRoute(path: '/tenancy/:id', builder: (context, state) => TenancyDetailScreen(id: int.parse(state.pathParameters['id']!))),
      GoRoute(path: '/reviews', builder: (context, state) => const ReviewsScreen()),
      GoRoute(path: '/subscription', builder: (context, state) => const SubscriptionScreen()),
      GoRoute(path: '/verification', builder: (context, state) => const VerificationScreen()),
      GoRoute(path: '/wallet', builder: (context, state) => const WalletScreen()),
      GoRoute(path: '/wallet/withdraw', builder: (context, state) => const WithdrawScreen()),
      GoRoute(path: '/wallet/payout-accounts', builder: (context, state) => const PayoutAccountsScreen()),
      GoRoute(path: '/chat/:id', builder: (context, state) => ChatScreen(conversationId: state.pathParameters['id']!)),
      GoRoute(path: '/profile', builder: (context, state) => const ProfileScreen()),
      GoRoute(path: '/edit-profile', builder: (context, state) => const EditProfileScreen()),
      GoRoute(path: '/notifications', builder: (context, state) => const NotificationsScreen()),
      GoRoute(path: '/help', builder: (context, state) => const HelpSupportScreen()),
  ];
}

final routerProvider = Provider<GoRouter>((ref) {
  return GoRouter(
    navigatorKey: _rootNavigatorKey,
    initialLocation: '/',
    routes: buildAppRoutes(),
    redirect: (context, state) async {
      final token = await Storage.getToken();
      final isAuthRoute = state.matchedLocation == '/login' ||
          state.matchedLocation == '/signup' ||
          state.matchedLocation == '/forgot-password';
      if (token == null && !isAuthRoute) return '/login';
      if (token != null && isAuthRoute) return '/home';
      return null;
    },
  );
});
