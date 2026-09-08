import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/booking.dart';
import '../services/booking_service.dart';

class BookingsState {
  final List<Booking> upcomingBookings;
  final List<Booking> pastBookings;
  final List<Booking> cancelledBookings;
  final bool isLoading;
  final String? error;

  BookingsState({
    this.upcomingBookings = const [],
    this.pastBookings = const [],
    this.cancelledBookings = const [],
    this.isLoading = false,
    this.error,
  });

  BookingsState copyWith({
    List<Booking>? upcomingBookings,
    List<Booking>? pastBookings,
    List<Booking>? cancelledBookings,
    bool? isLoading,
    String? error,
    bool clearError = false,
  }) {
    return BookingsState(
      upcomingBookings: upcomingBookings ?? this.upcomingBookings,
      pastBookings: pastBookings ?? this.pastBookings,
      cancelledBookings: cancelledBookings ?? this.cancelledBookings,
      isLoading: isLoading ?? this.isLoading,
      error: clearError ? null : (error ?? this.error),
    );
  }
}

class BookingNotifier extends StateNotifier<BookingsState> {
  final BookingService _service = BookingService();

  BookingNotifier() : super(BookingsState()) {
    fetchBookings();
  }

  Future<void> fetchBookings() async {
    state = state.copyWith(isLoading: true, clearError: true);
    try {
      final all = await _service.getMyBookings();
      final upcoming = all.where((b) =>
          b.status == 'pending' || b.status == 'confirmed').toList();
      final past = all.where((b) => b.status == 'completed').toList();
      final cancelled = all.where((b) => b.status == 'cancelled').toList();

      state = state.copyWith(
        upcomingBookings: upcoming,
        pastBookings: past,
        cancelledBookings: cancelled,
        isLoading: false,
      );
    } catch (e) {
      state = state.copyWith(
        isLoading: false,
        error: e.toString(),
      );
    }
  }

  Future<bool> createBooking({
    required String propertyId,
    required DateTime startDate,
    required int numMonths,
    String paymentPlan = 'monthly',
    String? notes,
  }) async {
    try {
      await _service.createBooking(
        propertyId: propertyId,
        startDate: startDate,
        numMonths: numMonths,
        paymentPlan: paymentPlan,
        notes: notes,
      );
      await fetchBookings();
      return true;
    } catch (e) {
      state = state.copyWith(error: e.toString());
      return false;
    }
  }

  Future<bool> cancelBooking(String id) async {
    try {
      await _service.cancelBooking(id);
      await fetchBookings();
      return true;
    } catch (e) {
      state = state.copyWith(error: e.toString());
      return false;
    }
  }
}

final bookingProvider = StateNotifierProvider<BookingNotifier, BookingsState>((ref) {
  return BookingNotifier();
});
