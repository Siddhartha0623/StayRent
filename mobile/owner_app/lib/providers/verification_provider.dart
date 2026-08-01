import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/owner_verification.dart';
import '../services/verification_service.dart';

class VerificationState {
  final OwnerVerification? verification;
  final bool loading;
  final String? error;
  final bool submitted;

  VerificationState({this.verification, this.loading = false, this.error, this.submitted = false});

  VerificationState copyWith({OwnerVerification? verification, bool? loading, String? error, bool? submitted}) {
    return VerificationState(
      verification: verification ?? this.verification,
      loading: loading ?? this.loading,
      error: error,
      submitted: submitted ?? this.submitted,
    );
  }
}

class VerificationNotifier extends StateNotifier<VerificationState> {
  final _service = VerificationService();

  VerificationNotifier() : super(VerificationState());

  Future<void> checkStatus() async {
    state = state.copyWith(loading: true);
    try {
      final v = await _service.getVerificationStatus();
      state = state.copyWith(verification: v, loading: false);
    } catch (e) {
      state = state.copyWith(loading: false, error: e.toString());
    }
  }

  Future<bool> submitVerification(Map<String, dynamic> data) async {
    state = state.copyWith(loading: true);
    try {
      await _service.submitVerification(data);
      state = state.copyWith(loading: false, submitted: true);
      await checkStatus();
      return true;
    } catch (e) {
      state = state.copyWith(loading: false, error: e.toString());
      return false;
    }
  }
}

final verificationProvider = StateNotifierProvider<VerificationNotifier, VerificationState>((ref) {
  return VerificationNotifier();
});
