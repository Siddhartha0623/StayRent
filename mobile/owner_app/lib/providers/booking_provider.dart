import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../models/booking.dart';
import '../services/booking_service.dart';

class BookingState {
  final List<Booking> bookings;
  final bool loading;
  final String? error;

  BookingState({this.bookings = const [], this.loading = false, this.error});

  BookingState copyWith({List<Booking>? bookings, bool? loading, String? error}) {
    return BookingState(
      bookings: bookings ?? this.bookings,
      loading: loading ?? this.loading,
      error: error,
    );
  }
}

class BookingNotifier extends StateNotifier<BookingState> {
  final _service = BookingService();

  BookingNotifier() : super(BookingState());

  Future<void> fetchIncomingBookings({String? status}) async {
    state = state.copyWith(loading: true);
    try {
      final data = await _service.getIncomingBookings(status: status);
      final rawItems = data['items'] ?? data['bookings'];
      final bookings = rawItems is List
          ? rawItems.map((e) => Booking.fromJson(Map<String, dynamic>.from(e))).toList()
          : <Booking>[];
      state = state.copyWith(bookings: bookings, loading: false);
    } catch (e) {
      state = state.copyWith(loading: false, error: e.toString());
    }
  }

  Future<bool> acceptBooking(String id) async {
    try {
      await _service.approveBooking(id);
      state = state.copyWith(
        bookings: state.bookings.map((b) =>
          b.id.toString() == id ? Booking(
            id: b.id, propertyId: b.propertyId, propertyTitle: b.propertyTitle,
            studentId: b.studentId, studentName: b.studentName,
            studentPhone: b.studentPhone, studentPhoto: b.studentPhoto,
            startDate: b.startDate, endDate: b.endDate,
            status: 'confirmed', totalAmount: b.totalAmount,
            notes: b.notes, createdAt: b.createdAt, updatedAt: b.updatedAt,
          ) : b
        ).toList(),
      );
      return true;
    } catch (e) {
      return false;
    }
  }

  Future<bool> rejectBooking(String id) async {
    try {
      await _service.rejectBooking(id);
      state = state.copyWith(
        bookings: state.bookings.map((b) =>
          b.id.toString() == id ? Booking(
            id: b.id, propertyId: b.propertyId, propertyTitle: b.propertyTitle,
            studentId: b.studentId, studentName: b.studentName,
            studentPhone: b.studentPhone, studentPhoto: b.studentPhoto,
            startDate: b.startDate, endDate: b.endDate,
            status: 'cancelled', totalAmount: b.totalAmount,
            notes: b.notes, createdAt: b.createdAt, updatedAt: b.updatedAt,
          ) : b
        ).toList(),
      );
      return true;
    } catch (e) {
      return false;
    }
  }
}

final bookingProvider = StateNotifierProvider<BookingNotifier, BookingState>((ref) {
  return BookingNotifier();
});
