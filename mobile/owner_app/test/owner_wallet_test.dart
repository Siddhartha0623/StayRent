import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:google_fonts/google_fonts.dart';

import 'package:stayrent_owner/config/routes.dart';
import 'package:stayrent_owner/config/theme.dart';
import 'package:stayrent_owner/models/owner_wallet.dart';
import 'package:stayrent_owner/providers/booking_provider.dart';
import 'package:stayrent_owner/providers/dashboard_provider.dart';
import 'package:stayrent_owner/providers/notification_provider.dart';
import 'package:stayrent_owner/providers/property_provider.dart';
import 'package:stayrent_owner/providers/subscription_provider.dart';
import 'package:stayrent_owner/providers/verification_provider.dart';
import 'package:stayrent_owner/providers/wallet_provider.dart';
import 'package:stayrent_owner/screens/wallet/payout_accounts_screen.dart';
import 'package:stayrent_owner/screens/wallet/wallet_screen.dart';
import 'package:stayrent_owner/screens/wallet/withdraw_screen.dart';
import 'package:stayrent_owner/widgets/loading_shimmer.dart';

const MethodChannel _secureStorageChannel =
    MethodChannel('plugins.it_nomads.com/flutter_secure_storage');

// ---------------------------------------------------------------------------
// Fixtures
// ---------------------------------------------------------------------------

WalletBalance _balance({
  double available = 45000,
  double earned = 50000,
  double hold = 5000,
  double withdrawn = 0,
  double min = 100,
  double max = 1000000,
  bool verified = true,
}) {
  return WalletBalance(
    ownerId: 1,
    balance: available,
    availableBalance: available,
    totalEarned: earned,
    totalWithdrawn: withdrawn,
    pendingHold: hold,
    overdrawn: 0,
    minWithdrawal: min,
    maxWithdrawal: max,
    isVerified: verified,
    canWithdraw: verified && available > 0,
  );
}

List<OwnerPayoutAccount> _accounts() {
  return const [
    OwnerPayoutAccount(
      id: 10,
      method: 'bank',
      label: 'HDFC Bank',
      bankName: 'HDFC Bank',
      accountHolder: 'Rahul Sharma',
      maskedAccountNumber: '••••••••••3322',
      maskedIfsc: 'HDFC0000123',
      upiHolder: null,
      maskedUpiId: '',
      isDefault: true,
      isVerified: true,
      verifiedAt: '2026-01-10T10:00:00Z',
      isActive: true,
    ),
    OwnerPayoutAccount(
      id: 11,
      method: 'upi',
      label: '',
      upiHolder: 'Rahul Sharma',
      maskedUpiId: 'r***@okbank',
      maskedAccountNumber: '',
      maskedIfsc: '',
      isDefault: false,
      isVerified: false,
      isActive: true,
    ),
  ];
}

OwnerWalletLedgerEntry _creditEntry() {
  return OwnerWalletLedgerEntry(
    id: 1,
    kind: 'credit',
    amount: 20000,
    balanceAfter: 20000,
    source: 'rent_installment',
    tenancyId: 5,
    rentInstallmentId: 9,
    description: 'Rent installment #9 for 2BHK',
    createdAt: DateTime(2026, 1, 1, 10, 30),
  );
}

OwnerWithdrawal _pendingWithdrawal() {
  return OwnerWithdrawal(
    id: 1,
    amount: 5000,
    status: 'pending',
    method: 'bank',
    bankName: 'HDFC Bank',
    accountHolder: 'Rahul Sharma',
    maskedAccountNumber: '••••3322',
    maskedIfsc: '',
    maskedUpiId: '',
    referenceId: 'WD-100001',
    requestedAt: DateTime(2026, 1, 15, 9, 0),
  );
}

// ---------------------------------------------------------------------------
// Provider fakes (no network)
// ---------------------------------------------------------------------------

class _FakeWalletNotifier extends WalletNotifier {
  _FakeWalletNotifier(this.result, {this.withdrawGate}) : super() {
    state = result;
  }

  final WalletState result;
  final Completer<void>? withdrawGate;
  int withdrawCalls = 0;
  int cancelCalls = 0;
  int addCalls = 0;
  int setDefaultCalls = 0;
  int removeCalls = 0;

  @override
  Future<void> fetchBalance() async {}

  @override
  Future<void> fetchLedger({bool refresh = false}) async {}

  @override
  Future<void> fetchWithdrawals({bool refresh = false}) async {}

  @override
  Future<void> fetchAccounts() async {}

  @override
  Future<void> loadMoreLedger() async {}

  @override
  Future<void> loadMoreWithdrawals() async {}

  @override
  Future<void> refreshAll() async {}

  @override
  Future<int> requestWithdrawal({
    required double amount,
    int? payoutAccountId,
  }) async {
    withdrawCalls++;
    if (withdrawGate != null) await withdrawGate!.future;
    return 1;
  }

  @override
  Future<void> cancelWithdrawal(int id) async {
    cancelCalls++;
  }

  @override
  Future<int> addPayoutAccount(Map<String, dynamic> payload) async {
    addCalls++;
    return 1;
  }

  @override
  Future<void> setDefaultPayoutAccount(int id) async {
    setDefaultCalls++;
  }

  @override
  Future<void> removePayoutAccount(int id) async {
    removeCalls++;
  }
}

class _FakeVerificationNotifier extends VerificationNotifier {
  _FakeVerificationNotifier() : super();

  @override
  Future<void> checkStatus() async {}
}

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

// ---------------------------------------------------------------------------
// Pump helpers
// ---------------------------------------------------------------------------

Future<void> _pumpFrames(WidgetTester tester,
    {int frames = 5, Duration step = const Duration(milliseconds: 100)}) async {
  for (var i = 0; i < frames; i++) {
    await tester.pump(step);
  }
}

Future<_FakeWalletNotifier> _pumpWallet(
  WidgetTester tester, {
  required WalletState state,
  Completer<void>? withdrawGate,
  String location = '/wallet',
  List<Override> extraOverrides = const [],
}) async {
  final fake = _FakeWalletNotifier(state, withdrawGate: withdrawGate);
  final router = GoRouter(initialLocation: location, routes: buildAppRoutes());
  await tester.pumpWidget(ProviderScope(
    overrides: [
      walletProvider.overrideWith((ref) => fake),
      ...extraOverrides,
    ],
    child: MaterialApp.router(theme: AppTheme.lightTheme, routerConfig: router),
  ));
  await _pumpFrames(tester);
  return fake;
}

/// Pumps the withdraw flow through a root scaffold that pushes the real
/// WithdrawScreen so GoRouter `pop` has somewhere to return to.
Future<_FakeWalletNotifier> _pumpWithdrawFlow(
  WidgetTester tester, {
  required WalletState state,
  Completer<void>? withdrawGate,
}) async {
  final fake = _FakeWalletNotifier(state, withdrawGate: withdrawGate);
  final router = GoRouter(
    initialLocation: '/',
    routes: [
      GoRoute(path: '/', builder: (_, __) => const _RootLauncher()),
      GoRoute(path: '/withdraw', builder: (_, __) => const WithdrawScreen()),
      GoRoute(path: '/verification', builder: (_, __) => const _DummyScreen('Verification')),
      GoRoute(
          path: '/wallet/payout-accounts',
          builder: (_, __) => const _DummyScreen('Payout accounts')),
    ],
  );
  await tester.pumpWidget(ProviderScope(
    overrides: [walletProvider.overrideWith((ref) => fake)],
    child: MaterialApp.router(theme: AppTheme.lightTheme, routerConfig: router),
  ));
  await _pumpFrames(tester);
  await tester.tap(find.text('open withdraw'));
  await _pumpFrames(tester, frames: 8);
  expect(find.byType(WithdrawScreen), findsOneWidget);
  return fake;
}

WalletState _stateFor({
  WalletBalance? balance,
  List<OwnerWalletLedgerEntry> ledger = const [],
  List<OwnerWithdrawal> withdrawals = const [],
  List<OwnerPayoutAccount> accounts = const [],
  String? error,
  bool isLoading = false,
  bool accountsLoading = false,
}) {
  return WalletState(
    balance: balance ?? _balance(),
    ledger: ledger,
    withdrawals: withdrawals,
    accounts: accounts,
    error: error,
    isLoading: isLoading,
    accountsLoading: accountsLoading,
  );
}

Future<void> _scrollTo(WidgetTester tester, Finder finder) async {
  await tester.scrollUntilVisible(finder, 200,
      scrollable: find.byType(Scrollable).first);
  await _pumpFrames(tester, frames: 2);
}

Future<void> _tapContinue(WidgetTester tester) async {
  await _scrollTo(tester, find.text('Continue'));
  await tester.tap(find.text('Continue'));
  await _pumpFrames(tester, frames: 2);
}

Future<void> _tapConfirm(WidgetTester tester) async {
  await _scrollTo(tester, find.text('Confirm Withdrawal'));
  await tester.tap(find.text('Confirm Withdrawal'));
  await _pumpFrames(tester, frames: 2);
}

// ---------------------------------------------------------------------------
// WalletScreen
// ---------------------------------------------------------------------------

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

  group('WalletScreen', () {
    testWidgets('shows loading shimmer while balance loads', (tester) async {
      await _pumpWallet(tester,
          state: const WalletState(isLoading: true));
      expect(find.byType(LoadingShimmer), findsOneWidget);
    });

    testWidgets('renders available balance and earned/hold/withdrawn stats',
        (tester) async {
      await _pumpWallet(
          tester,
          state: _stateFor(
              balance: _balance(
                  available: 45000,
                  earned: 50000,
                  hold: 5000,
                  withdrawn: 15000)));
      expect(find.text('Available Balance'), findsOneWidget);
      expect(find.text('₹45,000.00'), findsOneWidget);
      expect(find.text('Earned'), findsOneWidget);
      expect(find.text('On Hold'), findsOneWidget);
      expect(find.text('Withdrawn'), findsOneWidget);
      expect(find.text('₹15,000.00'), findsWidgets);
    });

    testWidgets('shows verification hint on the balance card when unverified',
        (tester) async {
      await _pumpWallet(
          tester, state: _stateFor(balance: _balance(verified: false)));
      expect(find.text('Complete verification to withdraw'), findsOneWidget);
    });

    testWidgets('renders ledger transactions with signed amounts',
        (tester) async {
      await _pumpWallet(
          tester, state: _stateFor(ledger: [_creditEntry()]));
      expect(find.text('Transactions'), findsOneWidget);
      expect(find.text('Earnings'), findsOneWidget);
      expect(find.text('+₹20,000.00'), findsOneWidget);
      expect(find.text('Rent installment #9 for 2BHK'), findsOneWidget);
      expect(find.text('Bal ₹20,000.00'), findsOneWidget);
    });

    testWidgets('renders withdrawals with status pill and masked payout',
        (tester) async {
      await _pumpWallet(
          tester, state: _stateFor(withdrawals: [_pendingWithdrawal()]));
      expect(find.text('Withdrawals'), findsOneWidget);
      expect(find.text('Pending'), findsWidgets);
      expect(find.text('Bank · ••••3322'), findsOneWidget);
      expect(find.text('₹5,000.00'), findsWidgets);
      expect(find.text('WD-100001'), findsNothing);
    });

    testWidgets('shows empty states when there is no activity', (tester) async {
      await _pumpWallet(tester, state: _stateFor());
      expect(find.text('No transactions yet'), findsOneWidget);
      expect(find.text('No withdrawals yet'), findsOneWidget);
    });

    testWidgets('shows the error banner and retry button', (tester) async {
      await _pumpWallet(
          tester, state: _stateFor(error: 'Could not reach server'));
      expect(find.text('Could not reach server'), findsOneWidget);
      expect(find.text('Retry'), findsOneWidget);
    });

    testWidgets('Withdraw Money navigates to the withdraw screen',
        (tester) async {
      await _pumpWallet(
          tester, state: _stateFor(accounts: _accounts()));
      await tester.tap(find.text('Withdraw Money'));
      await _pumpFrames(tester, frames: 8);
      expect(find.byType(WithdrawScreen), findsOneWidget);
    });

    testWidgets('Payout Accounts navigates to the payout screen',
        (tester) async {
      await _pumpWallet(tester, state: _stateFor());
      await tester.tap(find.text('Payout Accounts'));
      await _pumpFrames(tester, frames: 8);
      expect(find.byType(PayoutAccountsScreen), findsOneWidget);
    });
  });

  group('WithdrawScreen', () {
    testWidgets('shows the verification gate when the owner is not verified',
        (tester) async {
      await _pumpWithdrawFlow(
          tester,
          state: _stateFor(
              balance: _balance(verified: false),
              accounts: _accounts()));
      expect(find.text('Verification required'), findsOneWidget);
      expect(find.text('Go to Verification'), findsOneWidget);
    });

    testWidgets('shows loading placeholder while accounts load',
        (tester) async {
      await _pumpWithdrawFlow(
          tester,
          state: _stateFor(accountsLoading: true));
      expect(find.byType(CircularProgressIndicator), findsOneWidget);
    });

    testWidgets('selects the default verified account and shows masked details',
        (tester) async {
      await _pumpWithdrawFlow(
          tester, state: _stateFor(accounts: _accounts()));
      expect(find.text('HDFC Bank'), findsOneWidget);
      expect(find.text('••••••••••3322 · IFSC HDFC0000123 · Default'),
          findsOneWidget);
      expect(find.text('Awaiting admin verification'), findsOneWidget);
      expect(find.text('r***@okbank'), findsWidgets);
    });

    testWidgets('blocks amounts below the minimum', (tester) async {
      await _pumpWithdrawFlow(
          tester,
          state: _stateFor(
              balance: _balance(available: 45000, min: 100),
              accounts: _accounts()));
      await tester.enterText(find.byType(TextField), '50');
      await _tapContinue(tester);
      expect(find.text('Minimum withdrawal is ₹100.00'), findsOneWidget);
      expect(find.byType(WithdrawScreen), findsOneWidget);
    });

    testWidgets('rejects amounts that exceed the available balance',
        (tester) async {
      await _pumpWithdrawFlow(
          tester,
          state: _stateFor(
              balance: _balance(available: 45000, min: 100),
              accounts: _accounts()));
      await tester.enterText(find.byType(TextField), '90000');
      await _tapContinue(tester);
      expect(find.text('Insufficient available balance'), findsOneWidget);
    });

    testWidgets('rejects empty input', (tester) async {
      await _pumpWithdrawFlow(
          tester, state: _stateFor(accounts: _accounts()));
      await _tapContinue(tester);
      expect(find.text('Enter an amount'), findsOneWidget);
    });

    testWidgets('submits a withdrawal and pops back with a success message',
        (tester) async {
      final fake = await _pumpWithdrawFlow(
          tester,
          state: _stateFor(
              balance: _balance(available: 45000),
              accounts: _accounts()));
      await tester.enterText(find.byType(TextField), '5000');
      await _tapContinue(tester);
      expect(find.text('Confirmation'), findsOneWidget);
      expect(find.text('₹5,000.00'), findsWidgets);
      expect(find.text('₹40,000.00'), findsOneWidget); // available after

      await _tapConfirm(tester);
      await _pumpFrames(tester, frames: 8);

      expect(fake.withdrawCalls, 1);
      expect(find.byType(WithdrawScreen), findsNothing);
      expect(find.text('Withdrawal request submitted for review.'),
          findsOneWidget);
    });

    testWidgets('prevents a double submit while a request is in flight',
        (tester) async {
      final gate = Completer<void>();
      final fake = await _pumpWithdrawFlow(
          tester,
          state: _stateFor(
              balance: _balance(available: 45000),
              accounts: _accounts()),
          withdrawGate: gate);
      await tester.enterText(find.byType(TextField), '5000');
      await _tapContinue(tester);

      await _tapConfirm(tester);
      expect(fake.withdrawCalls, 1);
      expect(find.byType(CircularProgressIndicator), findsWidgets);

      // The confirm button is now disabled and showing a spinner; tapping it
      // again must not fire another request.
      await tester.tap(find.byType(ElevatedButton).last,
          warnIfMissed: false);
      await _pumpFrames(tester, frames: 2);
      expect(fake.withdrawCalls, 1);

      gate.complete();
      await _pumpFrames(tester, frames: 8);
      expect(fake.withdrawCalls, 1);
      expect(find.byType(WithdrawScreen), findsNothing);
    });

    testWidgets('can go back to editing before confirming', (tester) async {
      await _pumpWithdrawFlow(
          tester,
          state: _stateFor(
              balance: _balance(available: 45000),
              accounts: _accounts()));
      await tester.enterText(find.byType(TextField), '5000');
      await _tapContinue(tester);
      expect(find.text('Confirmation'), findsOneWidget);

      await _scrollTo(tester, find.text('Edit'));
      await tester.tap(find.text('Edit'));
      await _pumpFrames(tester, frames: 2);
      expect(find.text('Confirmation'), findsNothing);
      expect(find.text('Continue'), findsOneWidget);
    });
  });

  group('PayoutAccountsScreen', () {
    testWidgets('renders accounts with badges and masked details',
        (tester) async {
      await _pumpWallet(
          tester,
          state: _stateFor(accounts: _accounts()),
          location: '/wallet/payout-accounts');
      expect(find.byType(PayoutAccountsScreen), findsOneWidget);
      expect(find.text('HDFC Bank'), findsOneWidget);
      expect(find.textContaining('••••••••••3322'), findsOneWidget);
      expect(find.textContaining('IFSC HDFC0000123'), findsOneWidget);
      expect(find.text('Default'), findsOneWidget);
      expect(find.text('Verified'), findsOneWidget);
      expect(find.text('Awaiting review'), findsOneWidget);
      expect(find.text('r***@okbank'), findsOneWidget);
    });

    testWidgets('shows the empty state when there are no accounts',
        (tester) async {
      await _pumpWallet(
          tester, state: _stateFor(), location: '/wallet/payout-accounts');
      expect(find.text('No payout accounts yet'), findsOneWidget);
    });

    testWidgets('removes an account after confirmation', (tester) async {
      final fake = await _pumpWallet(
          tester,
          state: _stateFor(accounts: _accounts()),
          location: '/wallet/payout-accounts');
      await tester.tap(find.text('Remove').first);
      await _pumpFrames(tester, frames: 2);
      expect(find.text('Remove payout account?'), findsOneWidget);

      await tester.tap(find.descendant(
        of: find.byType(AlertDialog),
        matching: find.text('Remove'),
      ));
      await _pumpFrames(tester, frames: 8);
      expect(fake.removeCalls, 1);
      expect(find.text('Payout account removed.'), findsOneWidget);
    });

    testWidgets('add bank sheet validates the account number', (tester) async {
      await _pumpWallet(
          tester, state: _stateFor(), location: '/wallet/payout-accounts');
      await tester.tap(find.text('Add Bank Account'));
      await _pumpFrames(tester, frames: 4);

      final fields = find.byType(TextField);
      expect(fields, findsNWidgets(5)); // bank, holder, account, ifsc, label

      // Fill everything valid except an account number that is too short.
      await tester.enterText(fields.at(0), 'HDFC Bank');
      await tester.enterText(fields.at(1), 'Rahul Sharma');
      await tester.enterText(fields.at(2), '123');
      await tester.enterText(fields.at(3), 'HDFC0000123');

      await tester.tap(find.widgetWithText(ElevatedButton, 'Add Bank Account'));
      await _pumpFrames(tester, frames: 2);
      expect(find.text('Account number must be 6 to 20 digits'), findsOneWidget);
    });

    testWidgets('add bank sheet accepts a valid bank account', (tester) async {
      final fake = await _pumpWallet(
          tester, state: _stateFor(), location: '/wallet/payout-accounts');
      await tester.tap(find.text('Add Bank Account'));
      await _pumpFrames(tester, frames: 4);

      final fields = find.byType(TextField);
      await tester.enterText(fields.at(0), 'HDFC Bank');
      await tester.enterText(fields.at(1), 'Rahul Sharma');
      await tester.enterText(fields.at(2), '123456789012');
      await tester.enterText(fields.at(3), 'HDFC0000123');

      await tester.tap(find.widgetWithText(ElevatedButton, 'Add Bank Account'));
      await _pumpFrames(tester, frames: 8);
      expect(fake.addCalls, 1);
      expect(
          find.text(
              'Payout account added. It must be verified by an admin before it can be used for a withdrawal.'),
          findsOneWidget);
    });
  });

  group('Wallet entry points', () {
    testWidgets('Home Earnings card opens the wallet', (tester) async {
      await _pumpWallet(
        tester,
        state: _stateFor(),
        location: '/home',
        extraOverrides: [
          propertyProvider
              .overrideWith((ref) => _FakePropertyNotifier(PropertyState())),
          bookingProvider
              .overrideWith((ref) => _FakeBookingNotifier(BookingState())),
          subscriptionProvider.overrideWith(
              (ref) => _FakeSubscriptionNotifier(SubscriptionState())),
          dashboardProvider
              .overrideWith((ref) => _FakeDashboardNotifier(DashboardState())),
          notificationProvider.overrideWith(
              (ref) => _FakeNotificationNotifier(NotificationState())),
        ],
      );
      await tester.dragUntilVisible(find.text('Earnings'),
          find.byType(CustomScrollView).first, const Offset(0, -200));
      await _pumpFrames(tester, frames: 3);
      await tester.tap(find.text('Earnings'));
      await _pumpFrames(tester, frames: 8);
      expect(find.byType(WalletScreen), findsOneWidget);
    });

    testWidgets('Profile Wallet tile opens the wallet', (tester) async {
      await _pumpWallet(
          tester,
          state: _stateFor(),
          location: '/profile',
          extraOverrides: [
            verificationProvider
                .overrideWith((ref) => _FakeVerificationNotifier()),
            notificationProvider.overrideWith(
                (ref) => _FakeNotificationNotifier(NotificationState())),
          ]);
      await tester.tap(find.text('Wallet'));
      await _pumpFrames(tester, frames: 8);
      expect(find.byType(WalletScreen), findsOneWidget);
    });
  });

  group('Models', () {
    test('formatWalletAmount formats rupees with two decimals', () {
      expect(formatWalletAmount(45000), '₹45,000.00');
      expect(formatWalletAmount(100), '₹100.00');
      expect(formatWalletAmount(1234.5), '₹1,234.50');
    });

    test('WalletBalance.fromJson parses string and numeric values', () {
      final balance = WalletBalance.fromJson({
        'owner_id': 7,
        'balance': '20000.50',
        'available_balance': 20000.5,
        'total_earned': '50000',
        'total_withdrawn': 30000,
        'pending_hold': 5000,
        'overdrawn': 0,
        'min_withdrawal': '100.00',
        'max_withdrawal': '1000000.00',
        'is_verified': true,
        'can_withdraw': true,
      });
      expect(balance.ownerId, 7);
      expect(balance.availableBalance, 20000.5);
      expect(balance.totalEarned, 50000);
      expect(balance.totalWithdrawn, 30000);
      expect(balance.minWithdrawal, 100);
      expect(balance.maxWithdrawal, 1000000);
      expect(balance.isVerified, isTrue);
      expect(balance.canWithdraw, isTrue);
    });

    test('OwnerWithdrawal parsing exposes masked payout and labels', () {
      final wd = OwnerWithdrawal.fromJson({
        'id': 1,
        'amount': '5000.00',
        'status': 'pending',
        'method': 'bank',
        'bank_name': 'HDFC Bank',
        'account_holder': 'Rahul Sharma',
        'masked_account_number': '••••3322',
        'reference_id': 'WD-100001',
        'requested_at': '2026-01-15T09:00:00Z',
      });
      expect(wd.statusLabel, 'Pending');
      expect(wd.methodLabel, 'Bank');
      expect(wd.maskedDisplay, '••••3322');
      expect(wd.isPending, isTrue);
      expect(wd.referenceId, 'WD-100001');
    });

    test('payout account details are masked and never raw', () {
      final account = OwnerPayoutAccount.fromJson({
        'id': 10,
        'method': 'bank',
        'bank_name': 'HDFC Bank',
        'account_holder': 'Rahul Sharma',
        'masked_account_number': '••••••••••3322',
        'masked_ifsc': 'HDFC0000123',
        'is_default': true,
        'is_verified': true,
        'is_active': true,
      });
      expect(account.isDefault, isTrue);
      expect(account.verificationLabel, 'Verified');
      expect(account.displayName, 'HDFC Bank');
      expect(account.maskedDetails, '••••••••••3322\nIFSC HDFC0000123');
      // Raw account number must never be present.
      expect(account.maskedDetails.contains('123456789012'), isFalse);
    });

    test('UPI payout accounts use the masked UPI id', () {
      final account = OwnerPayoutAccount.fromJson({
        'id': 11,
        'method': 'upi',
        'upi_holder': 'Rahul Sharma',
        'masked_upi_id': 'r***@okbank',
        'is_default': false,
        'is_verified': false,
        'is_active': true,
      });
      expect(account.isUpI, isTrue);
      expect(account.maskedDetails, 'r***@okbank');
      expect(account.verificationLabel, 'Awaiting review');
    });
  });
}

class _RootLauncher extends StatelessWidget {
  const _RootLauncher();

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Center(
        child: Builder(
          builder: (context) => ElevatedButton(
            onPressed: () => context.push('/withdraw'),
            child: const Text('open withdraw'),
          ),
        ),
      ),
    );
  }
}

class _DummyScreen extends StatelessWidget {
  final String title;

  const _DummyScreen(this.title);

  @override
  Widget build(BuildContext context) {
    return Scaffold(appBar: AppBar(title: Text(title)), body: Text(title));
  }
}