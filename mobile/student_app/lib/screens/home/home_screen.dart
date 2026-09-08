import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../config/theme.dart';
import '../../providers/location_provider.dart';
import '../../widgets/bottom_nav.dart';

class HomeScreen extends ConsumerStatefulWidget {
  final Widget child;
  const HomeScreen({super.key, required this.child});

  @override
  ConsumerState<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends ConsumerState<HomeScreen> {
  int _currentIndex = 0;

  int _getLocationIndex(GoRouterState state) {
    final loc = state.matchedLocation;
    if (loc.startsWith('/home')) return 0;
    if (loc.startsWith('/search')) return 1;
    if (loc.startsWith('/services')) return 2;
    if (loc.startsWith('/bookings')) return 3;
    if (loc.startsWith('/profile')) return 4;
    return 0;
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref.read(locationProvider.notifier).getCurrentLocation();
    });
  }

  @override
  Widget build(BuildContext context) {
    final routerState = GoRouterState.of(context);
    _currentIndex = _getLocationIndex(routerState);

    return Scaffold(
      body: widget.child,
      floatingActionButton: FloatingActionButton(
        onPressed: () => context.push('/emergency'),
        backgroundColor: AppColors.error,
        child: const Icon(Icons.sos, color: Colors.white),
      ),
      bottomNavigationBar: MainBottomNav(
        currentIndex: _currentIndex,
        onTap: (index) {
          switch (index) {
            case 0:
              context.go('/home');
            case 1:
              context.go('/search');
            case 2:
              context.go('/services');
            case 3:
              context.go('/bookings');
            case 4:
              context.go('/profile');
          }
        },
      ),
    );
  }
}
