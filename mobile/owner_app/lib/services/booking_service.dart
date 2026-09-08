import '../config/constants.dart';
import '../models/booking.dart';
import 'api_service.dart';

class BookingService {
  final _api = ApiService();

  Future<Map<String, dynamic>> getIncomingBookings({String? status, int page = 1}) async {
    final params = <String, dynamic>{'page': page};
    if (status != null) params['status'] = status;
    final response = await _api.get(ApiConstants.bookings, queryParameters: params);
    final data = _api.extractData(response);
    return data is Map<String, dynamic> ? data : <String, dynamic>{};
  }

  Future<Booking> getBookingById(String id) async {
    final response = await _api.get(ApiConstants.bookingById(id));
    final data = _api.extractData(response);
    return Booking.fromJson(data is Map<String, dynamic>
        ? (data['booking'] is Map<String, dynamic> ? data['booking'] as Map<String, dynamic> : data)
        : <String, dynamic>{});
  }

  Future<Map<String, dynamic>> approveBooking(String id) async {
    final response = await _api.post(
      ApiConstants.approveBooking,
      data: {'id': id},
    );
    return response.data;
  }

  Future<Map<String, dynamic>> rejectBooking(String id) async {
    final response = await _api.post(
      ApiConstants.rejectBooking,
      data: {'id': id},
    );
    return response.data;
  }

  List<Booking> parseBookings(dynamic data) {
    if (data is List) return data.map((e) => Booking.fromJson(e)).toList();
    if (data is Map && data['bookings'] != null) {
      return (data['bookings'] as List).map((e) => Booking.fromJson(e)).toList();
    }
    return [];
  }
}
