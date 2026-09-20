import 'dart:async';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/user.dart';
import '../services/api_service.dart';
import '../services/auth_service.dart';
import '../utils/storage.dart';

enum AuthStatus { initial, loading, authenticated, unauthenticated, error }

class AuthState {
  final AuthStatus status;
  final User? user;
  final String? error;

  AuthState({this.status = AuthStatus.initial, this.user, this.error});

  AuthState copyWith({AuthStatus? status, User? user, String? error}) {
    return AuthState(
      status: status ?? this.status,
      user: user ?? this.user,
      error: error,
    );
  }
}

class AuthNotifier extends StateNotifier<AuthState> {
  final _authService = AuthService();
  late final StreamSubscription<void> _sessionSub;

  AuthNotifier() : super(AuthState()) {
    _sessionSub = ApiService.onSessionExpired.listen((_) {
      if (state.status == AuthStatus.authenticated) {
        state = state.copyWith(status: AuthStatus.unauthenticated);
      }
    });
  }

  @override
  void dispose() {
    _sessionSub.cancel();
    super.dispose();
  }

  Future<void> checkAuth() async {
    state = state.copyWith(status: AuthStatus.loading);
    try {
      final token = await Storage.getToken();
      if (token == null) {
        state = state.copyWith(status: AuthStatus.unauthenticated);
        return;
      }
      final user = await _authService.getCurrentUser();
      if (user != null) {
        state = state.copyWith(status: AuthStatus.authenticated, user: user);
      } else {
        state = state.copyWith(status: AuthStatus.unauthenticated);
      }
    } catch (e) {
      state = state.copyWith(status: AuthStatus.unauthenticated);
    }
  }

  Future<void> login(String email, String password) async {
    state = state.copyWith(status: AuthStatus.loading);
    try {
      final data = await _authService.login(email: email, password: password);
      final user = data['user'] != null ? User.fromJson(data['user']) : null;
      state = state.copyWith(status: AuthStatus.authenticated, user: user);
    } catch (e) {
      state = state.copyWith(status: AuthStatus.error, error: _extractError(e));
    }
  }

  Future<void> signup(String name, String email, String phone, String password, String otp, String aadhaarNumber) async {
    state = state.copyWith(status: AuthStatus.loading);
    try {
      final data = await _authService.signup(
        fullName: name, email: email, phone: phone, password: password, otp: otp, aadhaarNumber: aadhaarNumber,
      );
      final user = data['user'] != null ? User.fromJson(data['user']) : null;
      state = state.copyWith(status: AuthStatus.authenticated, user: user);
    } catch (e) {
      state = state.copyWith(status: AuthStatus.error, error: _extractError(e));
    }
  }

  Future<void> logout() async {
    await _authService.logout();
    state = AuthState(status: AuthStatus.unauthenticated);
  }

  Future<void> forgotPassword(String email) async {
    await _authService.forgotPassword(email);
  }

  Future<void> refreshUser() async {
    final user = await _authService.getCurrentUser();
    if (user != null) {
      state = state.copyWith(user: user);
    }
  }

  void updateUser(User user) {
    state = state.copyWith(user: user);
  }

  String _extractError(dynamic e) {
    if (e is ApiException) {
      if (e.errors != null && e.errors!.isNotEmpty) {
        return e.errors!.values.first.toString();
      }
      return e.message;
    }
    if (e is Exception) return e.toString().replaceFirst('Exception: ', '');
    return 'An unexpected error occurred';
  }
}

final authProvider = StateNotifierProvider<AuthNotifier, AuthState>((ref) {
  return AuthNotifier();
});
