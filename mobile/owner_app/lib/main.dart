import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:firebase_core/firebase_core.dart';
import 'firebase_options.dart';
import 'config/theme.dart';
import 'config/routes.dart';
import 'providers/notification_provider.dart';
import 'services/fcm_service.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  try {
    await Firebase.initializeApp(
      options: DefaultFirebaseOptions.currentPlatform,
    );
  } catch (e) {
    debugPrint('Firebase initialization failed: $e');
  }
  // FCM push notifications (complements in-app DB notifications).
  try {
    await FcmService.instance.init();
  } catch (e) {
    debugPrint('FCM init failed: $e');
  }
  SystemChrome.setPreferredOrientations([
    DeviceOrientation.portraitUp,
    DeviceOrientation.portraitDown,
  ]);
  SystemChrome.setSystemUIOverlayStyle(const SystemUiOverlayStyle(
    statusBarColor: Colors.transparent,
    statusBarIconBrightness: Brightness.dark,
  ));
  runApp(const ProviderScope(child: StayRentOwnerApp()));
}

class StayRentOwnerApp extends ConsumerWidget {
  const StayRentOwnerApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final router = ref.watch(routerProvider);
    ref.watch(notificationProvider);
    // Wire FCM push to in-app state + navigation (complement only).
    FcmService.instance.onForegroundMessage = () async {
      ref.read(notificationProvider.notifier).fetchUnreadCount();
    };
    FcmService.instance.onMessageTap = (type, id) {
      switch (type) {
        case 'booking' when id.isNotEmpty:
          router.go('/booking/$id');
        case 'tenancy' when id.isNotEmpty:
          router.go('/tenancy/$id');
        case 'rent' when id.isNotEmpty:
          router.go('/tenancies');
        case 'message' when id.isNotEmpty:
          router.go('/chat/$id');
        default:
          router.go('/notifications');
      }
    };
    return MaterialApp.router(
      title: 'StayRent Owner',
      debugShowCheckedModeBanner: false,
      theme: AppTheme.lightTheme,
      darkTheme: AppTheme.darkTheme,
      themeMode: ThemeMode.light,
      routerConfig: router,
    );
  }
}
