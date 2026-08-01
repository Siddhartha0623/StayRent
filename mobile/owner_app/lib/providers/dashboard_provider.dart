import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../services/dashboard_service.dart';

class DashboardState {
  final double totalRevenue;
  final int totalBookings;
  final int completedBookings;
  final int pendingBookings;
  final bool loading;
  final String? error;

  DashboardState({
    this.totalRevenue = 0,
    this.totalBookings = 0,
    this.completedBookings = 0,
    this.pendingBookings = 0,
    this.loading = false,
    this.error,
  });

  DashboardState copyWith({
    double? totalRevenue,
    int? totalBookings,
    int? completedBookings,
    int? pendingBookings,
    bool? loading,
    String? error,
  }) {
    return DashboardState(
      totalRevenue: totalRevenue ?? this.totalRevenue,
      totalBookings: totalBookings ?? this.totalBookings,
      completedBookings: completedBookings ?? this.completedBookings,
      pendingBookings: pendingBookings ?? this.pendingBookings,
      loading: loading ?? this.loading,
      error: error,
    );
  }
}

class DashboardNotifier extends StateNotifier<DashboardState> {
  final _service = DashboardService();

  DashboardNotifier() : super(DashboardState());

  Future<void> fetchDashboard() async {
    state = state.copyWith(loading: true);
    try {
      final data = await _service.getDashboard();
      final bookings = data['bookings'] ?? {};
      state = state.copyWith(
        totalRevenue: (bookings['total_revenue'] ?? 0).toDouble(),
        totalBookings: bookings['total'] ?? 0,
        completedBookings: bookings['completed'] ?? 0,
        pendingBookings: bookings['pending'] ?? 0,
        loading: false,
      );
    } catch (e) {
      state = state.copyWith(loading: false, error: e.toString());
    }
  }
}

final dashboardProvider = StateNotifierProvider<DashboardNotifier, DashboardState>((ref) {
  return DashboardNotifier();
});
