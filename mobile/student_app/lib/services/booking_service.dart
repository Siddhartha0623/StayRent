import 'package:dio/dio.dart';
import '../config/constants.dart';
import '../models/booking.dart';
import 'api_service.dart';

class BookingService {
  final ApiService _api = ApiService();

  Future<Booking> createBooking({
    required String propertyId,
    required DateTime startDate,
    required int numMonths,
    String paymentPlan = 'monthly',
    String? notes,
  }) async {
    try {
      final response = await _api.post(
        ApiConstants.createBooking,
        data: {
          'property_id': propertyId,
          'start_date': startDate.toIso8601String().split('T')[0],
          'num_months': numMonths,
          'payment_plan': paymentPlan,
          'notes': notes,
        },
      );
      final data = _api.extractData(response);
      return Booking.fromJson(data is Map<String, dynamic> ? data : <String, dynamic>{});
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
      final data = _api.extractData(response);
      if (data is List) {
        return data.map((json) => Booking.fromJson(json)).toList();
      }
      if (data is Map && data['items'] != null) {
        return (data['items'] as List).map((json) => Booking.fromJson(json)).toList();
      }
      if (data is Map && data['results'] != null) {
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
      final data = _api.extractData(response);
      return Booking.fromJson(data is Map<String, dynamic> ? data : <String, dynamic>{});
    } on DioException catch (e) {
      throw _handleError(e);
    }
  }

  Future<Booking> getBookingById(String id) async {
    try {
      final response = await _api.get(ApiConstants.bookingById(id));
      final data = _api.extractData(response);
      return Booking.fromJson(data is Map<String, dynamic> ? data : <String, dynamic>{});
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
  ///   manual  -> gateway == 'manual' (dev/test only; confirm via confirmManual())
  ///   razorpay -> gateway_order_id / amount / currency / key_id / payment_order_id
  ///
  /// [kind] is the paid entity: 'tenancy' (monthly/full_upfront checkout),
  /// 'booking' (legacy lump-sum), or 'rent_installment' (a single month's rent).
  Future<Map<String, dynamic>> createPaymentOrder(int entityId, {String kind = 'tenancy'}) async {
    final response = await _api.post(
      ApiConstants.createPaymentOrder,
      data: {'kind': kind, 'id': entityId},
    );
    final data = _api.extractData(response);
    if (data is! Map<String, dynamic>) {
      throw Exception('Invalid payment order response');
    }
    return data;
  }

  /// Dev/test manual confirmation (manual driver only - runs the exact same
  /// verified capture as the signed webhook; rejected in production).
  Future<void> confirmPayment({required int paymentOrderId, required String paymentMethod}) async {
    await _api.post(
      ApiConstants.confirmPayment,
      data: {
        'payment_order_id': paymentOrderId,
        'payment_method': paymentMethod,
      },
    );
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
