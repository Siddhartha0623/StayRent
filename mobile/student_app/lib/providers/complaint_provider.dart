import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/complaint.dart';
import '../services/complaint_service.dart';

class ComplaintState {
  final List<Complaint> complaints;
  final bool isLoading;
  final bool hasMore;
  final int page;
  final String? error;

  ComplaintState({
    this.complaints = const [],
    this.isLoading = false,
    this.hasMore = true,
    this.page = 1,
    this.error,
  });

  ComplaintState copyWith({
    List<Complaint>? complaints,
    bool? isLoading,
    bool? hasMore,
    int? page,
    String? error,
    bool clearError = false,
  }) {
    return ComplaintState(
      complaints: complaints ?? this.complaints,
      isLoading: isLoading ?? this.isLoading,
      hasMore: hasMore ?? this.hasMore,
      page: page ?? this.page,
      error: clearError ? null : (error ?? this.error),
    );
  }
}

class ComplaintNotifier extends StateNotifier<ComplaintState> {
  final ComplaintService _service = ComplaintService();

  ComplaintNotifier() : super(ComplaintState());

  Future<void> fetchComplaints() async {
    state = state.copyWith(isLoading: true, clearError: true, page: 1);
    try {
      final data = await _service.getComplaints(page: 1);
      final items = _service.parseComplaints(data);
      final pagination = data['pagination'];
      final totalPages = (pagination as Map?)?['total_pages'] ?? 1;
      state = state.copyWith(
        complaints: items,
        isLoading: false,
        hasMore: 1 < (totalPages ?? 1),
        page: 1,
      );
    } catch (e) {
      state = state.copyWith(isLoading: false, error: e.toString());
    }
  }

  Future<void> loadMore() async {
    if (state.isLoading || !state.hasMore) return;
    final nextPage = state.page + 1;
    state = state.copyWith(isLoading: true);
    try {
      final data = await _service.getComplaints(page: nextPage);
      final items = _service.parseComplaints(data);
      final pagination = data['pagination'];
      final totalPages = (pagination as Map?)?['total_pages'] ?? nextPage;
      state = state.copyWith(
        complaints: [...state.complaints, ...items],
        isLoading: false,
        hasMore: nextPage < (totalPages ?? nextPage),
        page: nextPage,
      );
    } catch (e) {
      state = state.copyWith(isLoading: false, error: e.toString());
    }
  }

  Future<void> refresh() async {
    await fetchComplaints();
  }

  Future<bool> createComplaint({
    required String targetType,
    required int targetId,
    required String subject,
    required String message,
  }) async {
    try {
      await _service.createComplaint(
        targetType: targetType,
        targetId: targetId,
        subject: subject,
        message: message,
      );
      await fetchComplaints();
      return true;
    } catch (e) {
      state = state.copyWith(error: e.toString());
      return false;
    }
  }
}

final complaintProvider = StateNotifierProvider<ComplaintNotifier, ComplaintState>((ref) {
  return ComplaintNotifier();
});
