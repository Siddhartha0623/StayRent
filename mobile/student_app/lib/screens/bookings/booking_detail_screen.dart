import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:cached_network_image/cached_network_image.dart';
import '../../config/theme.dart';
import '../../config/constants.dart';
import '../../services/booking_service.dart';
import '../../models/booking.dart';
import '../../utils/formatters.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/badge_widget.dart';
import '../../widgets/error_widget.dart';

class BookingDetailScreen extends ConsumerStatefulWidget {
  final String bookingId;
  const BookingDetailScreen({super.key, required this.bookingId});

  @override
  ConsumerState<BookingDetailScreen> createState() => _BookingDetailScreenState();
}

class _BookingDetailScreenState extends ConsumerState<BookingDetailScreen> {
  final BookingService _service = BookingService();
  Booking? _booking;
  bool _isLoading = true;
  String? _error;
  bool _isCancelling = false;

  @override
  void initState() {
    super.initState();
    _loadBooking();
  }

  Future<void> _loadBooking() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final booking = await _service.getBookingById(widget.bookingId);
      if (mounted) setState(() { _booking = booking; _isLoading = false; });
    } catch (e) {
      if (mounted) setState(() { _error = e.toString(); _isLoading = false; });
    }
  }

  Future<void> _cancelBooking() async {
    final confirm = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Cancel Booking'),
        content: const Text('Are you sure you want to cancel this booking?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('No')),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Yes, Cancel', style: TextStyle(color: AppColors.error)),
          ),
        ],
      ),
    );

    if (confirm == true) {
      setState(() => _isCancelling = true);
      try {
        await _service.cancelBooking(widget.bookingId);
        await _loadBooking();
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(content: Text('Booking cancelled'), backgroundColor: AppColors.success),
          );
        }
      } catch (e) {
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text(e.toString()), backgroundColor: AppColors.error),
          );
        }
      }
      if (mounted) setState(() => _isCancelling = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_isLoading) {
      return Scaffold(appBar: AppBar(), body: const Center(child: CircularProgressIndicator()));
    }
    if (_error != null || _booking == null) {
      return Scaffold(
        appBar: AppBar(),
        body: ErrorStateWidget(message: _error ?? 'Booking not found', onRetry: _loadBooking),
      );
    }

    final booking = _booking!;
    return Scaffold(
      appBar: AppBar(title: const Text('Booking Details')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(16),
              child: booking.propertyImage != null
                  ? CachedNetworkImage(
                      imageUrl: booking.propertyImage!,
                      width: double.infinity,
                      height: 200,
                      fit: BoxFit.cover,
                      errorWidget: (_, __, ___) => Container(
                        height: 200, color: AppColors.borderLight,
                        child: const Icon(Icons.home, size: 48, color: AppColors.textHintLight),
                      ),
                    )
                  : Container(
                      height: 200, color: AppColors.borderLight,
                      child: const Icon(Icons.home, size: 48, color: AppColors.textHintLight),
                    ),
            ),
            const SizedBox(height: 16),
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Expanded(
                  child: Text(booking.propertyName, style: Theme.of(context).textTheme.headlineSmall),
                ),
                StatusBadge(status: booking.status),
              ],
            ),
            const SizedBox(height: 20),
            _buildInfoRow(Icons.calendar_today, 'Duration',
                '${Formatters.formatDate(booking.startDate)} - ${Formatters.formatDate(booking.endDate)}'),
            const SizedBox(height: 12),
            _buildInfoRow(Icons.timer, 'Duration', '${booking.durationMonths} month${booking.durationMonths > 1 ? 's' : ''}'),
            const SizedBox(height: 12),
            _buildInfoRow(Icons.receipt_long, 'Payment Plan', booking.planLabel),
            const SizedBox(height: 12),
            if (booking.depositAmount > 0)
              Padding(
                padding: const EdgeInsets.only(bottom: 0),
                child: _buildInfoRow(Icons.savings, 'Refundable Deposit', '${AppConstants.defaultCurrency}${booking.depositAmount.round()}'),
              ),
            const SizedBox(height: 12),
            _buildInfoRow(Icons.person, 'Owner', booking.ownerName),
            const SizedBox(height: 20),
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: AppColors.primaryLight.withValues(alpha: 0.05),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Column(
                    children: [
                      const Text('Monthly Rent', style: TextStyle(fontSize: 12, color: AppColors.textSecondaryLight)),
                      const SizedBox(height: 4),
                      Text('${AppConstants.defaultCurrency}${booking.monthlyRent.round()}',
                          style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                    ],
                  ),
                  Column(
                    children: [
                      const Text('Pay Now', style: TextStyle(fontSize: 12, color: AppColors.textSecondaryLight)),
                      const SizedBox(height: 4),
                      Text('${AppConstants.defaultCurrency}${booking.checkoutAmount.round()}',
                          style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold, color: AppColors.primary)),
                    ],
                  ),
                ],
              ),
            ),
            if (booking.notes != null && booking.notes!.isNotEmpty) ...[
              const SizedBox(height: 16),
              Text('Notes', style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: 4),
              Text(booking.notes!, style: Theme.of(context).textTheme.bodyMedium),
            ],
            const SizedBox(height: 20),
            Text('Status Timeline', style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 12),
            _buildTimeline(booking),
            if (booking.status == 'confirmed') ...[
              const SizedBox(height: 24),
              SizedBox(
                width: double.infinity,
                child: CustomButton(
                  text: 'Pay Now ${AppConstants.defaultCurrency}${booking.checkoutAmount.round()}',
                  onPressed: () => context.push(
                    '/booking/${booking.id}/payment',
                    extra: {
                      'booking': booking,
                      'amount': booking.checkoutAmount,
                      'kind': 'tenancy',
                    },
                  ),
                  icon: Icons.payment,
                ),
              ),
            ],
            if (booking.canCancel) ...[
              const SizedBox(height: 12),
              SizedBox(
                width: double.infinity,
                child: CustomButton(
                  text: 'Cancel Booking',
                  isLoading: _isCancelling,
                  onPressed: _cancelBooking,
                  isOutlined: true,
                  foregroundColor: AppColors.error,
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _buildInfoRow(IconData icon, String label, String value) {
    return Row(
      children: [
        Icon(icon, size: 20, color: AppColors.primary),
        const SizedBox(width: 12),
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(label, style: const TextStyle(fontSize: 12, color: AppColors.textSecondaryLight)),
            Text(value, style: Theme.of(context).textTheme.bodyMedium),
          ],
        ),
      ],
    );
  }

  Widget _buildTimeline(Booking booking) {
    final steps = [
      ('Booking Requested', true, Icons.send),
      ('Confirmed', booking.status == 'confirmed' || booking.status == 'completed', Icons.check_circle),
      ('Active', booking.status == 'active' || booking.status == 'completed', Icons.home),
      ('Completed', booking.status == 'completed', Icons.done_all),
    ];
    if (booking.status == 'cancelled') {
      steps.clear();
      steps.add(('Booking Requested', true, Icons.send));
      steps.add(('Cancelled', true, Icons.cancel));
    }

    return Column(
      children: steps.map((step) {
        final (label, isActive, icon) = step;
        return Row(
          children: [
            Column(
              children: [
                Icon(icon, size: 20, color: isActive ? AppColors.primary : AppColors.textHintLight),
                if (step != steps.last)
                  Container(width: 2, height: 24, color: isActive ? AppColors.primary : AppColors.borderLight),
              ],
            ),
            const SizedBox(width: 12),
            Text(label, style: TextStyle(
              color: isActive ? AppColors.textPrimaryLight : AppColors.textHintLight,
              fontWeight: isActive ? FontWeight.w600 : FontWeight.normal,
            )),
          ],
        );
      }).toList(),
    );
  }
}
