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
  final String? message;

  AuthState({
    this.status = AuthStatus.initial,
    this.user,
    this.error,
    this.message,
  });

  AuthState copyWith({
    AuthStatus? status,
    User? user,
    String? error,
    String? message,
  }) {
    return AuthState(
      status: status ?? this.status,
      user: user ?? this.user,
      error: error,
      message: message,
    );
  }

  bool get isAuthenticated => status == AuthStatus.authenticated;
  bool get isLoading => status == AuthStatus.loading;
}

class AuthNotifier extends StateNotifier<AuthState> {
  final AuthService _authService = AuthService();
  late final StreamSubscription<void> _sessionSub;

  AuthNotifier() : super(AuthState()) {
    checkAuth();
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
      final token = await StorageService.getToken();
      if (token == null) {
        state = state.copyWith(status: AuthStatus.unauthenticated);
        return;
      }
      final user = await _authService.getCurrentUser();
      if (user != null) {
        state = state.copyWith(
          status: AuthStatus.authenticated,
          user: user,
        );
      } else {
        state = state.copyWith(status: AuthStatus.unauthenticated);
      }
    } catch (e) {
      state = state.copyWith(
        status: AuthStatus.unauthenticated,
        error: e.toString(),
      );
    }
  }

  Future<void> login({
    required String email,
    required String password,
  }) async {
    state = state.copyWith(status: AuthStatus.loading);
    try {
      final data = await _authService.login(
        email: email,
        password: password,
      );
      final user = data['user'] != null ? User.fromJson(data['user']) : null;
      state = state.copyWith(
        status: AuthStatus.authenticated,
        user: user,
      );
    } catch (e) {
      state = state.copyWith(
        status: AuthStatus.error,
        error: e.toString(),
      );
      rethrow;
    }
  }

  Future<void> signup({
    required String name,
    required String email,
    required String phone,
    required String password,
    required String otp,
    String role = 'student',
  }) async {
    state = state.copyWith(status: AuthStatus.loading);
    try {
      final data = await _authService.signup(
        name: name,
        email: email,
        phone: phone,
        password: password,
        otp: otp,
        role: role,
      );
      final user = data['user'] != null ? User.fromJson(data['user']) : null;
      state = state.copyWith(
        status: AuthStatus.authenticated,
        user: user,
        message: data['message'] as String?,
      );
    } catch (e) {
      state = state.copyWith(
        status: AuthStatus.error,
        error: e.toString(),
      );
      rethrow;
    }
  }

  Future<void> logout() async {
    await _authService.logout();
    state = AuthState(status: AuthStatus.unauthenticated);
  }

  Future<void> forgotPassword(String email) async {
    state = state.copyWith(status: AuthStatus.loading);
    try {
      await _authService.forgotPassword(email);
      state = state.copyWith(
        status: AuthStatus.unauthenticated,
        message: 'Password reset link sent to your email',
      );
    } catch (e) {
      state = state.copyWith(
        status: AuthStatus.error,
        error: e.toString(),
      );
      rethrow;
    }
  }

  void updateUser(User user) {
    state = state.copyWith(user: user);
  }

  void clearError() {
    state = state.copyWith(error: null);
  }

  void clearMessage() {
    state = state.copyWith(message: null);
  }
}

final authProvider = StateNotifierProvider<AuthNotifier, AuthState>((ref) {
  return AuthNotifier();
});
