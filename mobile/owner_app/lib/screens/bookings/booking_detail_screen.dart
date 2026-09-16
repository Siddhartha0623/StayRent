import 'package:flutter/material.dart';
import '../../config/theme.dart';
import '../../models/booking.dart';
import '../../services/booking_service.dart';

class BookingDetailScreen extends StatefulWidget {
  final String id;
  const BookingDetailScreen({super.key, required this.id});

  @override
  State<BookingDetailScreen> createState() => _BookingDetailScreenState();
}

class _BookingDetailScreenState extends State<BookingDetailScreen> {
  final _service = BookingService();
  Booking? _booking;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadBooking();
  }

  Future<void> _loadBooking() async {
    setState(() { _loading = true; _error = null; });
    try {
      final booking = await _service.getBookingById(widget.id);
      setState(() { _booking = booking; _loading = false; });
    } catch (e) {
      setState(() { _error = e.toString(); _loading = false; });
    }
  }

  Future<void> _approve() async {
    try {
      await _service.approveBooking(widget.id);
      _loadBooking();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Failed: $e'), backgroundColor: AppColors.error));
      }
    }
  }

  Future<void> _reject() async {
    try {
      await _service.rejectBooking(widget.id);
      _loadBooking();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Failed: $e'), backgroundColor: AppColors.error));
      }
    }
  }

  Color _statusColor(String status) {
    switch (status) {
      case 'pending': return AppColors.warning;
      case 'confirmed': return AppColors.secondary;
      case 'cancelled': return AppColors.error;
      case 'completed': return AppColors.primary;
      default: return AppColors.grey;
    }
  }

  Widget _buildTimeline(Booking booking) {
    final steps = ['pending', 'confirmed', 'completed'];
    final currentIdx = steps.indexOf(booking.status);
    final isCancelled = booking.status == 'cancelled';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text('Status Timeline', style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
        const SizedBox(height: 12),
        ...List.generate(steps.length, (i) {
          final step = steps[i];
          final isActive = !isCancelled && i <= currentIdx;
          final isCurrent = !isCancelled && i == currentIdx;
          return Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Column(
                children: [
                  Container(
                    width: 20,
                    height: 20,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      color: isActive ? _statusColor(step) : AppColors.lightGrey,
                      border: Border.all(color: isActive ? _statusColor(step) : AppColors.grey.withValues(alpha: 0.3), width: 2),
                    ),
                    child: isActive ? const Icon(Icons.check, size: 12, color: Colors.white) : null,
                  ),
                  if (i < steps.length - 1)
                    Container(width: 2, height: 32, color: isActive ? _statusColor(step).withValues(alpha: 0.5) : AppColors.lightGrey),
                ],
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.only(top: 1),
                  child: Text(
                    step[0].toUpperCase() + step.substring(1),
                    style: TextStyle(
                      fontSize: 14,
                      fontWeight: isCurrent ? FontWeight.bold : FontWeight.normal,
                      color: isActive ? AppColors.dark : AppColors.grey,
                    ),
                  ),
                ),
              ),
            ],
          );
        }),
        if (isCancelled)
          Padding(
            padding: const EdgeInsets.only(left: 32, top: 4),
            child: Text('Cancelled', style: TextStyle(fontWeight: FontWeight.bold, color: AppColors.error)),
          ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Booking Details')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Text(_error!, style: const TextStyle(color: AppColors.error)),
                      const SizedBox(height: 12),
                      ElevatedButton(onPressed: _loadBooking, child: const Text('Retry')),
                    ],
                  ),
                )
              : _booking == null
                  ? const Center(child: Text('Booking not found'))
                  : RefreshIndicator(
                      onRefresh: _loadBooking,
                      child: SingleChildScrollView(
                        physics: const AlwaysScrollableScrollPhysics(),
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Container(
                              width: double.infinity,
                              height: 180,
                              decoration: BoxDecoration(
                                color: AppColors.lightGrey,
                                borderRadius: BorderRadius.circular(12),
                              ),
                              child: _booking!.propertyTitle.isNotEmpty
                                  ? Center(
                                      child: Column(
                                        mainAxisAlignment: MainAxisAlignment.center,
                                        children: [
                                          const Icon(Icons.home, size: 48, color: AppColors.grey),
                                          const SizedBox(height: 8),
                                          Text(_booking!.propertyTitle,
                                            textAlign: TextAlign.center,
                                            style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
                                        ],
                                      ),
                                    )
                                  : const Icon(Icons.home, size: 48, color: AppColors.grey),
                            ),
                            const SizedBox(height: 16),
                            Row(
                              children: [
                                Expanded(child: Text(_booking!.propertyTitle,
                                  style: const TextStyle(fontSize: 20, fontWeight: FontWeight.bold))),
                                Container(
                                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
                                  decoration: BoxDecoration(
                                    color: _statusColor(_booking!.status).withValues(alpha: 0.1),
                                    borderRadius: BorderRadius.circular(12),
                                  ),
                                  child: Text(_booking!.statusLabel,
                                    style: TextStyle(fontWeight: FontWeight.w600, color: _statusColor(_booking!.status))),
                                ),
                              ],
                            ),
                            const SizedBox(height: 20),
                            _buildInfoRow(Icons.person, 'Student', _booking!.studentName),
                            if (_booking!.studentPhone != null)
                              _buildInfoRow(Icons.phone, 'Phone', _booking!.studentPhone!),
                            _buildInfoRow(Icons.calendar_today, 'Start Date', _booking!.startDate ?? 'N/A'),
                            _buildInfoRow(Icons.event, 'End Date', _booking!.endDate ?? 'N/A'),
                            _buildInfoRow(Icons.attach_money, 'Amount', '₹${_booking!.totalAmount.toStringAsFixed(0)}'),
                            if (_booking!.notes != null && _booking!.notes!.isNotEmpty)
                              _buildInfoRow(Icons.note, 'Notes', _booking!.notes!),
                            _buildInfoRow(Icons.access_time, 'Booked on', _booking!.createdAt),
                            const SizedBox(height: 24),
                            _buildTimeline(_booking!),
                            if (_booking!.status == 'pending') ...[
                              const SizedBox(height: 24),
                              Row(
                                children: [
                                  Expanded(
                                    child: OutlinedButton.icon(
                                      onPressed: _reject,
                                      icon: const Icon(Icons.close),
                                      label: const Text('Reject'),
                                      style: OutlinedButton.styleFrom(
                                        foregroundColor: AppColors.error,
                                        side: const BorderSide(color: AppColors.error),
                                        padding: const EdgeInsets.symmetric(vertical: 14),
                                      ),
                                    ),
                                  ),
                                  const SizedBox(width: 12),
                                  Expanded(
                                    child: ElevatedButton.icon(
                                      onPressed: _approve,
                                      icon: const Icon(Icons.check),
                                      label: const Text('Approve'),
                                      style: ElevatedButton.styleFrom(
                                        backgroundColor: AppColors.secondary,
                                        padding: const EdgeInsets.symmetric(vertical: 14),
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ],
                            const SizedBox(height: 24),
                          ],
                        ),
                      ),
                    ),
    );
  }

  Widget _buildInfoRow(IconData icon, String label, String value) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 18, color: AppColors.grey),
          const SizedBox(width: 12),
          SizedBox(
            width: 100,
            child: Text(label, style: const TextStyle(color: AppColors.grey, fontSize: 14)),
          ),
          Expanded(
            child: Text(value, style: const TextStyle(fontWeight: FontWeight.w500, fontSize: 14)),
          ),
        ],
      ),
    );
  }
}
