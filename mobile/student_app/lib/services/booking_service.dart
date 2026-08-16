import 'package:dio/dio.dart';
import '../config/constants.dart';
import '../models/booking.dart';
import 'api_service.dart';

class BookingService {
  final ApiService _api = ApiService();

  Future<Booking> createBooking({
    required String propertyId,
    required DateTime startDate,
    required DateTime endDate,
    String? notes,
  }) async {
    try {
      final response = await _api.post(
        ApiConstants.createBooking,
        data: {
          'property_id': propertyId,
          'start_date': startDate.toIso8601String().split('T')[0],
          'end_date': endDate.toIso8601String().split('T')[0],
          'notes': notes,
        },
      );
      return Booking.fromJson(response.data);
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<List<Booking>> getMyBookings({String? status}) async {
    try {
      final params = <String, dynamic>{};
      if (status != null) params['status'] = status;

      final response = await _api.get(
        ApiConstants.bookings,
        queryParameters: params,
      );
      final data = response.data;
      if (data is List) {
        return data.map((json) => Booking.fromJson(json)).toList();
      }
      if (data['results'] != null) {
        return (data['results'] as List).map((json) => Booking.fromJson(json)).toList();
      }
      return [];
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<Booking> cancelBooking(String id) async {
    try {
      final response = await _api.post(
        ApiConstants.cancelBooking,
        data: {'id': id},
      );
      return Booking.fromJson(response.data);
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<Booking> getBookingById(String id) async {
    try {
      final response = await _api.get(ApiConstants.bookingById(id));
      return Booking.fromJson(response.data);
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<void> payBooking(int bookingId, double amount, String paymentMethod) async {
    await _api.post(
      ApiConstants.payBooking,
      data: {
        'id': bookingId,
        'amount': amount,
        'payment_method': paymentMethod,
      },
    );
  }

  /// Create a server-side payment order. Returns the checkout payload:
  ///   manual  -> gateway == 'manual' (dev/test only; confirm via payBooking())
  ///   razorpay -> gateway_order_id / amount / currency / key_id / payment_order_id
  Future<Map<String, dynamic>> createPaymentOrder(int bookingId) async {
    final response = await _api.post(
      ApiConstants.createPaymentOrder,
      data: {'kind': 'booking', 'id': bookingId},
    );
    final data = _api.extractData(response);
    if (data is! Map<String, dynamic>) {
      throw Exception('Invalid payment order response');
    }
    return data;
  }

  /// Manual-mode confirmation only (legacy endpoint; rejected in production).
  Future<void> payBookingManual(int bookingId, double amount, String paymentMethod) =>
      payBooking(bookingId, amount, paymentMethod);

  /// Poll the server-side payment order until it settles. The order only moves
  /// to paid via the signed payment webhook - never from the client.
  Future<void> pollPaymentStatus(int paymentOrderId, String bookingId) async {
    for (var attempt = 0; attempt < 10; attempt++) {
      await Future<void>.delayed(const Duration(seconds: 3));
      try {
        final response = await _api.get(
          ApiConstants.paymentStatus(paymentOrderId.toString()),
        );
        final data = _api.extractData(response);
        final status = data is Map<String, dynamic> ? data['status'] : null;
        if (status == 'paid') return;
        if (status == 'failed') {
          throw Exception('Payment could not be completed. Please try again.');
        }
      } catch (e) {
        if (e is Exception && e.toString().contains('could not be completed')) rethrow;
        // transient errors keep polling
      }
    }
    throw Exception('We could not confirm your payment yet. Check your bookings shortly.');
  }

  String _handleError(DioException e) {
    if (e.response != null && e.response?.data != null) {
      final data = e.response!.data;
      if (data is Map<String, dynamic>) {
        return data['detail'] ?? data['message'] ?? 'An error occurred';
      }
    }
    return 'An error occurred';
  }
}
