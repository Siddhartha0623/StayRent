import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:google_fonts/google_fonts.dart';

import 'package:stayrent_owner/config/routes.dart';
import 'package:stayrent_owner/config/theme.dart';
import 'package:stayrent_owner/providers/booking_provider.dart';
import 'package:stayrent_owner/providers/dashboard_provider.dart';
import 'package:stayrent_owner/providers/notification_provider.dart';
import 'package:stayrent_owner/providers/property_provider.dart';
import 'package:stayrent_owner/providers/subscription_provider.dart';
import 'package:stayrent_owner/screens/bookings/bookings_screen.dart';
import 'package:stayrent_owner/screens/home/home_content.dart';
import 'package:stayrent_owner/screens/notifications/notifications_screen.dart';
import 'package:stayrent_owner/screens/property/property_list_screen.dart';
import 'package:stayrent_owner/widgets/loading_shimmer.dart';

const MethodChannel _secureStorageChannel =
    MethodChannel('plugins.it_nomads.com/flutter_secure_storage');

class _FakePropertyNotifier extends PropertyNotifier {
  _FakePropertyNotifier(this.result) : super();
  final PropertyState result;

  @override
  Future<void> fetchMyProperties({bool refresh = false}) async =>
      state = result;
}

class _FakeBookingNotifier extends BookingNotifier {
  _FakeBookingNotifier(this.result) : super();
  final BookingState result;

  @override
  Future<void> fetchIncomingBookings({String? status}) async => state = result;
}

class _FakeSubscriptionNotifier extends SubscriptionNotifier {
  _FakeSubscriptionNotifier(this.result) : super();
  final SubscriptionState result;

  @override
  Future<void> fetchCurrentSubscription() async => state = result;
}

class _FakeDashboardNotifier extends DashboardNotifier {
  _FakeDashboardNotifier(this.result) : super();
  final DashboardState result;

  @override
  Future<void> fetchDashboard() async => state = result;
}

class _FakeNotificationNotifier extends NotificationNotifier {
  _FakeNotificationNotifier(this.result) : super();
  final NotificationState result;

  @override
  Future<void> fetchNotifications() async => state = result;

  @override
  Future<void> fetchUnreadCount() async =>
      state = state.copyWith(unreadCount: result.unreadCount);

  @override
  Future<void> loadMore() async {}

  @override
  Future<void> markAsRead(int id) async {}

  @override
  Future<void> markAllAsRead() async => state = state.copyWith(unreadCount: 0);
}

List<Override> _overrides({
  BookingState? bookings,
  PropertyState? properties,
  SubscriptionState? subscription,
  DashboardState? dashboard,
  NotificationState? notifications,
}) {
  return [
    propertyProvider.overrideWith(
        (ref) => _FakePropertyNotifier(properties ?? PropertyState())),
    bookingProvider.overrideWith(
        (ref) => _FakeBookingNotifier(bookings ?? BookingState())),
    subscriptionProvider.overrideWith(
        (ref) => _FakeSubscriptionNotifier(subscription ?? SubscriptionState())),
    dashboardProvider.overrideWith(
        (ref) => _FakeDashboardNotifier(dashboard ?? DashboardState())),
    notificationProvider.overrideWith(
        (ref) => _FakeNotificationNotifier(notifications ?? NotificationState())),
  ];
}

/// Pumps a fixed number of frames so post-frame fetches settle and page
/// transitions finish, without waiting on spinners that never stop animating.
Future<void> _pumpFrames(WidgetTester tester,
    {int frames = 5, Duration step = const Duration(milliseconds: 100)}) async {
  for (var i = 0; i < frames; i++) {
    await tester.pump(step);
  }
}

Future<void> _pumpOwnerApp(
  WidgetTester tester, {
  String location = '/home',
  List<Override> overrides = const [],
}) async {
  final router = GoRouter(initialLocation: location, routes: buildAppRoutes());
  await tester.pumpWidget(ProviderScope(
    overrides: overrides,
    child: MaterialApp.router(theme: AppTheme.lightTheme, routerConfig: router),
  ));
  await _pumpFrames(tester);
}

Future<void> _scrollDown(WidgetTester tester) async {
  await tester.drag(find.byType(CustomScrollView).first, const Offset(0, -600));
  await _pumpFrames(tester, frames: 3);
}

Finder _tab(String label) => find.descendant(
      of: find.byType(BottomNavigationBar),
      matching: find.text(label),
    );

void main() {
  setUpAll(() {
    GoogleFonts.config.allowRuntimeFetching = false;
    TestWidgetsFlutterBinding.ensureInitialized();
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(_secureStorageChannel, (call) async {
      if (call.method == 'read' &&
          (call.arguments as Map)['key'] == 'auth_token') {
        return 'test-token';
      }
      return null;
    });
  });

  testWidgets('I2: /home renders the owner dashboard shell', (tester) async {
    await _pumpOwnerApp(tester, overrides: _overrides());

    expect(find.byType(HomeContent), findsOneWidget);
    expect(find.text('Overview'), findsOneWidget);
    expect(find.text('Properties'), findsOneWidget);
    expect(find.text('Earnings'), findsOneWidget);
    expect(find.byIcon(Icons.notifications_outlined), findsOneWidget);
    expect(find.byType(BottomNavigationBar), findsOneWidget);
    expect(_tab('Home'), findsOneWidget);
    expect(_tab('Bookings'), findsOneWidget);
    expect(_tab('Tenancy'), findsOneWidget);
    expect(_tab('Messages'), findsOneWidget);
    expect(_tab('Profile'), findsOneWidget);
    expect(find.text('Add Property'), findsOneWidget);

    await _scrollDown(tester);
    expect(find.text('Recent Bookings'), findsOneWidget);
    expect(find.text('No Bookings Yet'), findsOneWidget);
  });

  testWidgets('I2: dashboard is reachable again after leaving it',
      (tester) async {
    await _pumpOwnerApp(tester, overrides: _overrides());

    await tester.tap(_tab('Bookings'));
    await tester.pumpAndSettle();
    expect(find.byType(BookingsScreen), findsOneWidget);
    expect(find.byType(HomeContent), findsNothing);

    await tester.tap(_tab('Home'));
    await tester.pumpAndSettle();
    expect(find.byType(HomeContent), findsOneWidget);
    expect(find.byType(BookingsScreen), findsNothing);
  });

  testWidgets('I1: bell opens notifications and back returns to dashboard',
      (tester) async {
    await _pumpOwnerApp(tester, overrides: _overrides());

    expect(find.byIcon(Icons.notifications_outlined), findsOneWidget);
    await tester.tap(find.byIcon(Icons.notifications_outlined));
    await _pumpFrames(tester, frames: 8);

    expect(find.byType(NotificationsScreen), findsOneWidget);
    expect(find.text('Notifications'), findsWidgets);
    expect(find.byType(HomeContent), findsNothing);

    await tester.pageBack();
    await _pumpFrames(tester, frames: 8);
    expect(find.byType(HomeContent), findsOneWidget);
    expect(find.byType(NotificationsScreen), findsNothing);
  });

  testWidgets('I1: unread count is shown on the dashboard bell', (tester) async {
    await _pumpOwnerApp(
      tester,
      overrides: _overrides(
          notifications: NotificationState(unreadCount: 4, isLoading: false)),
    );

    expect(
      find.descendant(of: find.byType(Badge), matching: find.text('4')),
      findsOneWidget,
    );
  });

  testWidgets('dashboard property card opens the property list, back works',
      (tester) async {
    await _pumpOwnerApp(tester, overrides: _overrides());

    await tester.tap(find.widgetWithText(Card, 'Properties').first);
    await _pumpFrames(tester, frames: 8);

    expect(find.byType(PropertyListScreen), findsOneWidget);
    expect(find.text('My Properties'), findsOneWidget);
    expect(find.byType(BottomNavigationBar), findsOneWidget);

    await tester.pageBack();
    await _pumpFrames(tester, frames: 8);
    expect(find.byType(HomeContent), findsOneWidget);
  });

  testWidgets('dashboard shows loading shimmer while bookings load',
      (tester) async {
    await _pumpOwnerApp(
      tester,
      overrides: _overrides(bookings: BookingState(loading: true)),
    );

    await _scrollDown(tester);
    expect(find.byType(LoadingShimmer), findsOneWidget);
  });

  testWidgets('dashboard shows the empty bookings state', (tester) async {
    await _pumpOwnerApp(tester, overrides: _overrides());

    await _scrollDown(tester);
    expect(find.text('No Bookings Yet'), findsOneWidget);
  });

  testWidgets('dashboard shows error banner with retry when a load fails',
      (tester) async {
    await _pumpOwnerApp(
      tester,
      overrides: _overrides(dashboard: DashboardState(error: 'boom')),
    );

    expect(find.text("Couldn't load your dashboard. Pull down to retry."),
        findsOneWidget);

    await tester.tap(find.text('Retry'));
    await _pumpFrames(tester, frames: 2);
  });

  testWidgets('notifications show the loading state', (tester) async {
    await _pumpOwnerApp(
      tester,
      overrides: _overrides(
          notifications: NotificationState(isLoading: true, hasMore: false)),
    );
    await tester.tap(find.byIcon(Icons.notifications_outlined));
    await _pumpFrames(tester, frames: 8);

    expect(find.byType(NotificationsScreen), findsOneWidget);
    expect(find.byType(CircularProgressIndicator), findsOneWidget);
  });

  testWidgets('notifications show the error state with retry', (tester) async {
    await _pumpOwnerApp(
      tester,
      overrides: _overrides(
          notifications: NotificationState(error: 'failed', hasMore: false)),
    );
    await tester.tap(find.byIcon(Icons.notifications_outlined));
    await _pumpFrames(tester, frames: 8);

    expect(find.byType(NotificationsScreen), findsOneWidget);
    expect(find.text('failed'), findsOneWidget);
    expect(find.text('Retry'), findsOneWidget);
  });

  testWidgets('notifications show the empty state', (tester) async {
    await _pumpOwnerApp(
      tester,
      overrides: _overrides(notifications: NotificationState(hasMore: false)),
    );
    await tester.tap(find.byIcon(Icons.notifications_outlined));
    await _pumpFrames(tester, frames: 8);

    expect(find.text('No notifications yet'), findsOneWidget);
  });
}
