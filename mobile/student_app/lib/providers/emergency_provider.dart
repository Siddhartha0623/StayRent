import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/emergency_contact.dart';
import '../services/emergency_service.dart';

class EmergencyState {
  final List<EmergencyContact> contacts;
  final bool isLoadingContacts;
  final bool isSendingAlert;
  final bool alertSent;
  final String? error;
  final String? successMessage;

  EmergencyState({
    this.contacts = const [],
    this.isLoadingContacts = false,
    this.isSendingAlert = false,
    this.alertSent = false,
    this.error,
    this.successMessage,
  });

  EmergencyState copyWith({
    List<EmergencyContact>? contacts,
    bool? isLoadingContacts,
    bool? isSendingAlert,
    bool? alertSent,
    String? error,
    String? successMessage,
    bool clearError = false,
    bool clearSuccess = false,
  }) {
    return EmergencyState(
      contacts: contacts ?? this.contacts,
      isLoadingContacts: isLoadingContacts ?? this.isLoadingContacts,
      isSendingAlert: isSendingAlert ?? this.isSendingAlert,
      alertSent: alertSent ?? this.alertSent,
      error: clearError ? null : (error ?? this.error),
      successMessage: clearSuccess ? null : (successMessage ?? this.successMessage),
    );
  }
}

class EmergencyNotifier extends StateNotifier<EmergencyState> {
  final EmergencyService _service = EmergencyService();

  EmergencyNotifier() : super(EmergencyState()) {
    fetchContacts();
  }

  Future<void> fetchContacts() async {
    state = state.copyWith(isLoadingContacts: true, clearError: true);
    try {
      final contacts = await _service.getContacts();
      state = state.copyWith(
        contacts: contacts,
        isLoadingContacts: false,
      );
    } catch (e) {
      state = state.copyWith(
        isLoadingContacts: false,
        error: e.toString(),
      );
    }
  }

  Future<void> sendAlert({
    required double latitude,
    required double longitude,
    String? message,
  }) async {
    state = state.copyWith(isSendingAlert: true, clearError: true);
    try {
      await _service.sendAlert(
        latitude: latitude,
        longitude: longitude,
        message: message,
      );
      state = state.copyWith(
        isSendingAlert: false,
        alertSent: true,
        successMessage: 'Emergency alert sent successfully!',
      );
    } catch (e) {
      state = state.copyWith(
        isSendingAlert: false,
        error: e.toString(),
      );
    }
  }

  Future<bool> addContact({
    required String name,
    required String phone,
    required String relationship,
  }) async {
    try {
      await _service.addContact(
        name: name,
        phone: phone,
        relationship: relationship,
      );
      await fetchContacts();
      return true;
    } catch (e) {
      state = state.copyWith(error: e.toString());
      return false;
    }
  }

  Future<bool> deleteContact(String id) async {
    try {
      await _service.deleteContact(id);
      state = state.copyWith(
        contacts: state.contacts.where((c) => c.id != id).toList(),
      );
      return true;
    } catch (e) {
      state = state.copyWith(error: e.toString());
      return false;
    }
  }

  void resetAlert() {
    state = state.copyWith(alertSent: false);
  }

  void clearMessages() {
    state = state.copyWith(clearError: true, clearSuccess: true);
  }
}

final emergencyProvider = StateNotifierProvider<EmergencyNotifier, EmergencyState>((ref) {
  return EmergencyNotifier();
});
