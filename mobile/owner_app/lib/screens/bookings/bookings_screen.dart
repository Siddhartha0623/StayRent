import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import '../../config/theme.dart';
import '../../providers/booking_provider.dart';
import '../../widgets/loading_shimmer.dart';
import '../../widgets/empty_state.dart';

class BookingsScreen extends ConsumerStatefulWidget {
  const BookingsScreen({super.key});

  @override
  ConsumerState<BookingsScreen> createState() => _BookingsScreenState();
}

class _BookingsScreenState extends ConsumerState<BookingsScreen>
    with SingleTickerProviderStateMixin {
  late TabController _tabController;

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 4, vsync: this);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref.read(bookingProvider.notifier).fetchIncomingBookings();
    });
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final bookingState = ref.watch(bookingProvider);
    return Scaffold(
      appBar: AppBar(
        title: const Text('Bookings'),
        bottom: TabBar(
          controller: _tabController,
          tabs: const [
            Tab(text: 'Pending'),
            Tab(text: 'Confirmed'),
            Tab(text: 'Completed'),
            Tab(text: 'Cancelled'),
          ],
        ),
      ),
      body: bookingState.loading && bookingState.bookings.isEmpty
          ? const LoadingShimmer()
          : TabBarView(
              controller: _tabController,
              children: ['pending', 'confirmed', 'completed', 'cancelled']
                  .map((status) {
                final filtered = bookingState.bookings
                    .where((b) => b.status == status)
                    .toList();
                if (filtered.isEmpty) {
                  return RefreshIndicator(
                    onRefresh: () => ref
                        .read(bookingProvider.notifier)
                        .fetchIncomingBookings(status: status),
                    child: LayoutBuilder(
                      builder: (context, constraints) =>
                          SingleChildScrollView(
                        physics: const AlwaysScrollableScrollPhysics(),
                        child: SizedBox(
                          height: constraints.maxHeight,
                          child: EmptyState(
                            icon: Icons.calendar_today_outlined,
                            title: 'No $status bookings',
                            subtitle: status == 'pending'
                                ? 'Booking requests will appear here'
                                : '',
                          ),
                        ),
                      ),
                    ),
                  );
                }
                return RefreshIndicator(
                  onRefresh: () => ref
                      .read(bookingProvider.notifier)
                      .fetchIncomingBookings(status: status),
                  child: ListView.builder(
                    padding: const EdgeInsets.all(12),
                    itemCount: filtered.length,
                    itemBuilder: (context, i) {
                      final b = filtered[i];
                      return Card(
                        margin: const EdgeInsets.only(bottom: 12),
                        clipBehavior: Clip.antiAlias,
                        child: InkWell(
                          onTap: () => context.push('/booking/${b.id}'),
                          child: Padding(
                            padding: const EdgeInsets.all(16),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  children: [
                                    CircleAvatar(
                                      backgroundColor:
                                          AppColors.primary.withValues(alpha: 0.1),
                                      child: Text(
                                          b.studentName.isNotEmpty
                                              ? b.studentName[0].toUpperCase()
                                              : '?',
                                          style: const TextStyle(
                                              color: AppColors.primary,
                                              fontWeight: FontWeight.bold)),
                                    ),
                                    const SizedBox(width: 12),
                                    Expanded(
                                      child: Column(
                                        crossAxisAlignment:
                                            CrossAxisAlignment.start,
                                        children: [
                                          Text(b.studentName,
                                              style: const TextStyle(
                                                  fontWeight: FontWeight.w600)),
                                          Text(b.propertyTitle,
                                              style: TextStyle(
                                                  fontSize: 13,
                                                  color: AppColors.grey)),
                                        ],
                                      ),
                                    ),
                                    Container(
                                      padding: const EdgeInsets.symmetric(
                                          horizontal: 10, vertical: 4),
                                      decoration: BoxDecoration(
                                        color: _statusColor(b.status)
                                            .withValues(alpha: 0.1),
                                        borderRadius: BorderRadius.circular(12),
                                      ),
                                      child: Text(b.statusLabel,
                                          style: TextStyle(
                                              color: _statusColor(b.status),
                                              fontWeight: FontWeight.w600,
                                              fontSize: 12)),
                                    ),
                                  ],
                                ),
                                const SizedBox(height: 12),
                                if (b.startDate != null)
                                  Text(
                                      '📅 ${DateFormat('dd MMM yyyy').format(DateTime.parse(b.startDate!))} - ${b.endDate != null ? DateFormat('dd MMM yyyy').format(DateTime.parse(b.endDate!)) : 'Ongoing'}',
                                      style: TextStyle(
                                          fontSize: 13, color: AppColors.grey)),
                                const SizedBox(height: 4),
                                Text('₹${b.totalAmount.toStringAsFixed(0)}',
                                    style: const TextStyle(
                                        fontWeight: FontWeight.bold,
                                        fontSize: 18,
                                        color: AppColors.primary)),
                                if (status == 'pending') ...[
                                  const SizedBox(height: 12),
                                  Row(
                                    children: [
                                      Expanded(
                                        child: OutlinedButton(
                                          onPressed: () async {
                                            await ref
                                                .read(bookingProvider.notifier)
                                                .rejectBooking(b.id.toString());
                                          },
                                          style: OutlinedButton.styleFrom(
                                              foregroundColor: AppColors.error),
                                          child: const Text('Reject'),
                                        ),
                                      ),
                                      const SizedBox(width: 12),
                                      Expanded(
                                        child: ElevatedButton(
                                          onPressed: () async {
                                            await ref
                                                .read(bookingProvider.notifier)
                                                .acceptBooking(b.id.toString());
                                          },
                                          child: const Text('Accept'),
                                        ),
                                      ),
                                    ],
                                  ),
                                ],
                                if (status == 'confirmed') ...[
                                  const SizedBox(height: 12),
                                  Text(
                                      '📞 ${b.studentPhone ?? 'Contact student'}',
                                      style: TextStyle(
                                          fontSize: 13,
                                          color: AppColors.primary)),
                                ],
                              ],
                            ),
                          ),
                        ),
                      );
                    },
                  ),
                );
              }).toList(),
            ),
    );
  }

  Color _statusColor(String status) {
    switch (status) {
      case 'pending':
        return AppColors.warning;
      case 'confirmed':
        return AppColors.secondary;
      case 'completed':
        return AppColors.primary;
      case 'cancelled':
        return AppColors.error;
      default:
        return AppColors.grey;
    }
  }
}
