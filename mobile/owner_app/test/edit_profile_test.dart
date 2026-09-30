import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:google_fonts/google_fonts.dart';

import 'package:stayrent_owner/config/theme.dart';
import 'package:stayrent_owner/models/user.dart';
import 'package:stayrent_owner/providers/auth_provider.dart';
import 'package:stayrent_owner/screens/profile/edit_profile_screen.dart';

/// Minimal launcher so GoRouter's `pop` has somewhere to return to and the
/// Edit Profile route gets a real AppBar back button (pushed route).
class _RootLauncher extends StatelessWidget {
  const _RootLauncher();

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Center(
        child: TextButton(
          onPressed: () => context.push('/edit-profile'),
          child: const Text('open edit profile'),
        ),
      ),
    );
  }
}

class _FakeAuthNotifier extends AuthNotifier {
  _FakeAuthNotifier(this.user) : super() {
    state = AuthState(status: AuthStatus.authenticated, user: user);
  }

  final User user;
}

User _user() {
  return User(
    id: 1,
    uuid: 'u-1',
    fullName: 'Original Name',
    email: 'owner@example.com',
    phone: '9900000000',
    role: 'owner',
    location: 'Kolkata',
    isVerified: true,
    createdAt: '2026-01-01T00:00:00Z',
    updatedAt: '2026-01-01T00:00:00Z',
  );
}

Future<void> _pumpFrames(WidgetTester tester,
    {int frames = 5, Duration step = const Duration(milliseconds: 100)}) async {
  for (var i = 0; i < frames; i++) {
    await tester.pump(step);
  }
}

Future<_FakeAuthNotifier> _pumpEditProfile(WidgetTester tester) async {
  final notifier = _FakeAuthNotifier(_user());
  final router = GoRouter(
    initialLocation: '/',
    routes: [
      GoRoute(path: '/', builder: (_, __) => const _RootLauncher()),
      GoRoute(path: '/edit-profile', builder: (_, __) => const EditProfileScreen()),
    ],
  );
  await tester.pumpWidget(ProviderScope(
    overrides: [authProvider.overrideWith((ref) => notifier)],
    child: MaterialApp.router(theme: AppTheme.lightTheme, routerConfig: router),
  ));
  await _pumpFrames(tester);
  return notifier;
}

Future<void> _openEdit(WidgetTester tester) async {
  await tester.tap(find.text('open edit profile'));
  await _pumpFrames(tester, frames: 8);
  expect(find.byType(EditProfileScreen), findsOneWidget);
}

void main() {
  setUpAll(() {
    GoogleFonts.config.allowRuntimeFetching = false;
    TestWidgetsFlutterBinding.ensureInitialized();
  });

  testWidgets('I4: dirty form shows the discard dialog on back', (tester) async {
    await _pumpEditProfile(tester);
    await _openEdit(tester);

    await tester.enterText(find.byType(TextFormField).at(0), 'New Owner Name');
    await _pumpFrames(tester, frames: 1);

    await tester.pageBack();
    await _pumpFrames(tester, frames: 4);

    expect(find.text('Discard changes?'), findsOneWidget);
    expect(find.text('Keep Editing'), findsOneWidget);
    expect(find.text('Discard'), findsOneWidget);
    expect(find.byType(EditProfileScreen), findsOneWidget);
  });

  testWidgets('I4: Keep Editing preserves the screen and unsaved text',
      (tester) async {
    await _pumpEditProfile(tester);
    await _openEdit(tester);

    await tester.enterText(find.byType(TextFormField).at(0), 'New Owner Name');
    await _pumpFrames(tester, frames: 1);

    await tester.pageBack();
    await _pumpFrames(tester, frames: 4);
    await tester.tap(find.text('Keep Editing'));
    await _pumpFrames(tester, frames: 4);

    expect(find.byType(EditProfileScreen), findsOneWidget);
    expect(find.text('New Owner Name'), findsOneWidget);
    expect(find.text('Discard changes?'), findsNothing);
  });

  testWidgets('I4: Discard pops and does not modify the saved user',
      (tester) async {
    final notifier = await _pumpEditProfile(tester);
    await _openEdit(tester);

    await tester.enterText(find.byType(TextFormField).at(0), 'Should Not Save');
    await _pumpFrames(tester, frames: 1);

    await tester.pageBack();
    await _pumpFrames(tester, frames: 4);
    await tester.tap(find.text('Discard'));
    await _pumpFrames(tester, frames: 8);

    expect(find.byType(EditProfileScreen), findsNothing);
    expect(find.text('open edit profile'), findsOneWidget);
    expect(notifier.state.user!.fullName, 'Original Name');
    expect(notifier.state.user!.phone, '9900000000');
    expect(notifier.state.user!.location, 'Kolkata');
  });

  testWidgets('I4: clean form back pops immediately without a dialog',
      (tester) async {
    await _pumpEditProfile(tester);
    await _openEdit(tester);

    await tester.pageBack();
    await _pumpFrames(tester, frames: 8);

    expect(find.byType(EditProfileScreen), findsNothing);
    expect(find.text('Discard changes?'), findsNothing);
    expect(find.text('open edit profile'), findsOneWidget);
  });
}