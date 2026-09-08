import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:cached_network_image/cached_network_image.dart';
import '../../config/theme.dart';
import '../../config/constants.dart';
import '../../providers/booking_provider.dart';
import '../../models/booking.dart';
import '../../utils/formatters.dart';
import '../../widgets/badge_widget.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/loading_shimmer.dart';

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
    _tabController = TabController(length: 3, vsync: this);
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
        title: const Text('My Bookings'),
        automaticallyImplyLeading: false,
        actions: [
          IconButton(
            onPressed: () => context.push('/tenancies'),
            tooltip: 'My Tenancy',
            icon: const Icon(Icons.receipt_long_outlined),
          ),
        ],
        bottom: TabBar(
          controller: _tabController,
          labelColor: AppColors.primary,
          unselectedLabelColor: AppColors.textHintLight,
          indicatorColor: AppColors.primary,
          tabs: const [
            Tab(text: 'Upcoming'),
            Tab(text: 'Past'),
            Tab(text: 'Cancelled'),
          ],
        ),
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.read(bookingProvider.notifier).fetchBookings(),
        child: TabBarView(
          controller: _tabController,
          children: [
            _buildBookingList(bookingState.upcomingBookings, bookingState.isLoading, 'upcoming'),
            _buildBookingList(bookingState.pastBookings, bookingState.isLoading, 'past'),
            _buildBookingList(bookingState.cancelledBookings, bookingState.isLoading, 'cancelled'),
          ],
        ),
      ),
    );
  }

  Widget _buildBookingList(List<Booking> bookings, bool isLoading, String type) {
    if (isLoading && bookings.isEmpty) {
      return ListView.builder(
        itemCount: 3,
        padding: const EdgeInsets.all(16),
        itemBuilder: (_, __) => LoadingShimmer.listItem(),
      );
    }

    if (bookings.isEmpty) {
      return EmptyState(
        icon: type == 'upcoming' ? Icons.event_note : Icons.history,
        title: 'No $type bookings',
        message: type == 'upcoming'
            ? 'Book a property to see it here'
            : 'Your $type bookings will appear here',
      );
    }

    return ListView.separated(
      padding: const EdgeInsets.all(16),
      itemCount: bookings.length,
      separatorBuilder: (_, __) => const SizedBox(height: 12),
      itemBuilder: (context, index) => _buildBookingCard(bookings[index]),
    );
  }

  Widget _buildBookingCard(Booking booking) {
    return GestureDetector(
      onTap: () => context.push('/booking/${booking.id}'),
      child: Container(
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: Theme.of(context).cardTheme.color,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: Theme.of(context).dividerTheme.color ?? AppColors.borderLight),
        ),
        child: Row(
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(12),
              child: SizedBox(
                width: 80,
                height: 80,
                child: booking.propertyImage != null
                    ? CachedNetworkImage(
                        imageUrl: booking.propertyImage!,
                        fit: BoxFit.cover,
                        errorWidget: (_, __, ___) => Container(
                          color: AppColors.borderLight,
                          child: const Icon(Icons.home, color: AppColors.textHintLight),
                        ),
                      )
                    : Container(
                        color: AppColors.borderLight,
                        child: const Icon(Icons.home, color: AppColors.textHintLight),
                      ),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    booking.propertyName,
                    style: Theme.of(context).textTheme.titleSmall,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                  const SizedBox(height: 4),
                  Text(
                    '${Formatters.formatDate(booking.startDate)} - ${Formatters.formatDate(booking.endDate)}',
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                  const SizedBox(height: 4),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(
                        '${AppConstants.defaultCurrency}${booking.totalAmount.round()}',
                        style: Theme.of(context).textTheme.titleSmall?.copyWith(
                              color: AppColors.primary,
                              fontWeight: FontWeight.bold,
                            ),
                      ),
                      StatusBadge(status: booking.status),
                    ],
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
