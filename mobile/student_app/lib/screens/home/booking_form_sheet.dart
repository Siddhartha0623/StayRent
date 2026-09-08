import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../config/theme.dart';
import '../../config/constants.dart';
import '../../models/property.dart';
import '../../providers/booking_provider.dart';
import '../../utils/formatters.dart';
import '../../widgets/custom_button.dart';

class BookingFormSheet extends ConsumerStatefulWidget {
  final Property property;
  final VoidCallback onBooked;

  const BookingFormSheet({
    super.key,
    required this.property,
    required this.onBooked,
  });

  @override
  ConsumerState<BookingFormSheet> createState() => _BookingFormSheetState();
}

class _BookingFormSheetState extends ConsumerState<BookingFormSheet> {
  DateTime? _startDate;
  int _durationMonths = 1;
  String _paymentPlan = 'monthly';
  final _notesController = TextEditingController();
  bool _isSubmitting = false;

  @override
  void dispose() {
    _notesController.dispose();
    super.dispose();
  }

  double get _totalRent => widget.property.rent * _durationMonths;

  /// Payable at checkout: monthly = first month rent + deposit,
  /// full_upfront = whole rent + deposit.
  double get _checkoutAmount =>
      _paymentPlan == 'full_upfront'
          ? _totalRent + widget.property.deposit
          : widget.property.rent + widget.property.deposit;

  Future<void> _selectStartDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _startDate ?? DateTime.now().add(const Duration(days: 1)),
      firstDate: DateTime.now().add(const Duration(days: 1)),
      lastDate: DateTime.now().add(const Duration(days: 365)),
      builder: (context, child) {
        return Theme(
          data: Theme.of(context).copyWith(
            colorScheme: const ColorScheme.light(primary: AppColors.primary),
          ),
          child: child!,
        );
      },
    );
    if (picked != null) {
      setState(() => _startDate = picked);
    }
  }

  Future<void> _submit() async {
    if (_startDate == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Please select a start date'),
          backgroundColor: AppColors.warning,
        ),
      );
      return;
    }

    setState(() => _isSubmitting = true);

    final success = await ref.read(bookingProvider.notifier).createBooking(
          propertyId: widget.property.id,
          startDate: _startDate!,
          numMonths: _durationMonths,
          paymentPlan: _paymentPlan,
          notes: _notesController.text.trim().isNotEmpty
              ? _notesController.text.trim()
              : null,
        );

    setState(() => _isSubmitting = false);

    if (success && mounted) {
      widget.onBooked();
    } else if (mounted) {
      final state = ref.read(bookingProvider);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(state.error ?? 'Failed to create booking'),
          backgroundColor: AppColors.error,
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(
        bottom: MediaQuery.of(context).viewInsets.bottom,
      ),
      child: Container(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Center(
              child: Container(
                width: 40,
                height: 4,
                decoration: BoxDecoration(
                  color: AppColors.borderLight,
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
            ),
            const SizedBox(height: 16),
            Text(
              'Book ${widget.property.title}',
              style: Theme.of(context).textTheme.titleLarge,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
            const SizedBox(height: 20),
            GestureDetector(
              onTap: _selectStartDate,
              child: AbsorbPointer(
                child: TextFormField(
                  decoration: const InputDecoration(
                    labelText: 'Check-in Date',
                    prefixIcon: Icon(Icons.calendar_today),
                    hintText: 'Select start date',
                  ),
                  controller: TextEditingController(
                    text: _startDate != null
                        ? Formatters.formatDate(_startDate!)
                        : '',
                  ),
                ),
              ),
            ),
            const SizedBox(height: 16),
            Text('Duration', style: Theme.of(context).textTheme.titleSmall),
            const SizedBox(height: 8),
            Row(
              children: [
                _buildDurationChip(1),
                const SizedBox(width: 8),
                _buildDurationChip(3),
                const SizedBox(width: 8),
                _buildDurationChip(6),
                const SizedBox(width: 8),
                _buildDurationChip(12),
              ],
            ),
            const SizedBox(height: 16),
            Text('Payment Plan', style: Theme.of(context).textTheme.titleSmall),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(
                  child: _buildPlanChip('monthly', 'Monthly', 'Pay rent every month'),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: _buildPlanChip('full_upfront', 'Pay in Full', 'One-time payment'),
                ),
              ],
            ),
            const SizedBox(height: 16),
            TextField(
              controller: _notesController,
              maxLines: 3,
              decoration: const InputDecoration(
                labelText: 'Notes (optional)',
                hintText: 'Any special requests...',
                alignLabelWithHint: true,
              ),
            ),
            const SizedBox(height: 20),
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: AppColors.primaryLight.withValues(alpha: 0.05),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text('Pay Now', style: Theme.of(context).textTheme.bodySmall),
                      Text(
                        '${AppConstants.defaultCurrency}${_checkoutAmount.round()}',
                        style: const TextStyle(
                          fontSize: 24,
                          fontWeight: FontWeight.bold,
                          color: AppColors.primary,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 4),
                  Text(
                    widget.property.deposit > 0
                        ? 'Includes ${AppConstants.defaultCurrency}${widget.property.deposit.round()} refundable deposit'
                        : _paymentPlan == 'full_upfront'
                            ? 'Pay the entire rent upfront'
                            : 'Then ${AppConstants.defaultCurrency}${widget.property.rent.round()} each month',
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                  const SizedBox(height: 8),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(
                        '$_durationMonths month${_durationMonths > 1 ? 's' : ''}',
                        style: Theme.of(context).textTheme.bodySmall,
                      ),
                      Text(
                        '${AppConstants.defaultCurrency}${widget.property.rent.round()}/mo',
                        style: Theme.of(context).textTheme.bodySmall,
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 20),
            SizedBox(
              width: double.infinity,
              child: CustomButton(
                text: 'Confirm Booking',
                isLoading: _isSubmitting,
                onPressed: _submit,
              ),
            ),
            const SizedBox(height: 8),
          ],
        ),
      ),
    );
  }

  Widget _buildDurationChip(int months) {
    final isSelected = _durationMonths == months;
    return Expanded(
      child: GestureDetector(
        onTap: () => setState(() => _durationMonths = months),
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 10),
          decoration: BoxDecoration(
            color: isSelected ? AppColors.primary : Theme.of(context).cardTheme.color,
            borderRadius: BorderRadius.circular(8),
            border: Border.all(
              color: isSelected
                  ? AppColors.primary
                  : Theme.of(context).dividerTheme.color ?? AppColors.borderLight,
            ),
          ),
          child: Center(
            child: Text(
              '${months}mo',
              style: TextStyle(
                color: isSelected ? Colors.white : Theme.of(context).textTheme.bodyMedium?.color,
                fontWeight: FontWeight.w500,
                fontSize: 13,
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildPlanChip(String plan, String title, String subtitle) {
    final isSelected = _paymentPlan == plan;
    return GestureDetector(
      onTap: () => setState(() => _paymentPlan = plan),
      child: Container(
        padding: const EdgeInsets.symmetric(vertical: 10, horizontal: 12),
        decoration: BoxDecoration(
          color: isSelected ? AppColors.primaryLight.withValues(alpha: 0.15) : Theme.of(context).cardTheme.color,
          borderRadius: BorderRadius.circular(8),
          border: Border.all(
            color: isSelected
                ? AppColors.primary
                : Theme.of(context).dividerTheme.color ?? AppColors.borderLight,
            width: isSelected ? 1.5 : 1,
          ),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              title,
              style: TextStyle(
                color: isSelected ? AppColors.primary : Theme.of(context).textTheme.bodyMedium?.color,
                fontWeight: FontWeight.w600,
                fontSize: 14,
              ),
            ),
            const SizedBox(height: 2),
            Text(
              subtitle,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                color: AppColors.textSecondaryLight,
                fontSize: 11,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
