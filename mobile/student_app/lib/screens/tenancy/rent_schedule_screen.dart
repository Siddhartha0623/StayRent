import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../config/theme.dart';
import '../../config/constants.dart';
import '../../models/tenancy.dart';
import '../../services/tenancy_service.dart';
import '../../services/booking_service.dart';
import '../../services/razorpay_service.dart';
import '../../utils/formatters.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/loading_shimmer.dart';

class RentScheduleScreen extends ConsumerStatefulWidget {
  final int tenancyId;
  final Tenancy? tenancy;

  const RentScheduleScreen({super.key, required this.tenancyId, this.tenancy});

  @override
  ConsumerState<RentScheduleScreen> createState() => _RentScheduleScreenState();
}

class _RentScheduleScreenState extends ConsumerState<RentScheduleScreen> {
  final TenancyService _service = TenancyService();
  final BookingService _bookingService = BookingService();

  RentSchedule? _schedule;
  List<TenancyExtension> _extensions = [];
  Object? _error;
  bool _isLoading = true;
  bool _isRequesting = false;
  int? _payingInstallmentId;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final results = await Future.wait([
        _service.getRentSchedule(widget.tenancyId),
        _service.getExtensions(widget.tenancyId),
      ]);
      if (mounted) {
        setState(() {
          _schedule = results[0] as RentSchedule;
          _extensions = results[1] as List<TenancyExtension>;
        });
      }
    } catch (e) {
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _payInstallment(RentInstallment installment) async {
    if (_payingInstallmentId != null) return;
    setState(() => _payingInstallmentId = installment.id);
    final RazorpayService rzp = RazorpayService();
    try {
      final order = await _bookingService.createPaymentOrder(
        installment.id,
        kind: 'rent_installment',
      );

      if (order['gateway'] == 'manual') {
        await _bookingService.confirmPayment(
          paymentOrderId: order['payment_order_id'] as int,
          paymentMethod: 'upi',
        );
        await _bookingService.pollPaymentStatus(
          order['payment_order_id'] as int,
          'tenancy-${widget.tenancyId}',
        );
      } else {
        await rzp.checkout(
          key: order['key_id'] as String,
          orderId: order['gateway_order_id'] as String,
          amountPaise: (order['amount'] as num).toDouble().round() * 100,
          currency: order['currency'] as String,
          description: 'Rent - Month ${installment.month}',
        );
        await _bookingService.pollPaymentStatus(
          order['payment_order_id'] as int,
          'tenancy-${widget.tenancyId}',
        );
      }

      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Rent paid successfully!'),
            backgroundColor: AppColors.success,
          ),
        );
      }
      await _load();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(e.toString()),
            backgroundColor: AppColors.error,
          ),
        );
      }
    } finally {
      rzp.close();
      if (mounted) setState(() => _payingInstallmentId = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Rent Schedule')),
      body: _buildBody(),
    );
  }

  Widget _buildBody() {
    if (_isLoading) {
      return ListView.builder(
        padding: const EdgeInsets.all(16),
        itemCount: 3,
        itemBuilder: (_, __) => LoadingShimmer.listItem(),
      );
    }

    if (_error != null) {
      return EmptyState(
        icon: Icons.error_outline,
        title: 'Could not load rent schedule',
        message: _error.toString(),
      );
    }

    final schedule = _schedule;
    if (schedule == null || schedule.items.isEmpty) {
      return const EmptyState(
        icon: Icons.receipt_long,
        title: 'No rent due',
        message: 'This tenancy has no installments.',
      );
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          _buildSummary(schedule),
          const SizedBox(height: 20),
          Text('Installments', style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 12),
          ...schedule.items.map(
            (item) => _buildInstallmentCard(item, schedule),
          ),
          const SizedBox(height: 20),
          Text('Tenancy Extension', style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 8),
          ..._extensions.map(_buildExtensionCard),
          _buildExtensionAction(),
        ],
      ),
    );
  }

  Widget _buildExtensionCard(TenancyExtension ext) {
    final (label, color) = switch (ext.status) {
      'approved' => ('Approved', AppColors.success),
      'rejected' => ('Rejected', AppColors.error),
      _ => ('Pending approval', AppColors.warning),
    };
    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Theme.of(context).cardTheme.color,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: Theme.of(context).dividerTheme.color ?? AppColors.borderLight),
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  '${ext.requestedDays} days',
                  style: Theme.of(context).textTheme.titleSmall,
                ),
                if (ext.reason != null && ext.reason!.isNotEmpty)
                  Text(
                    ext.reason!,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
              ],
            ),
          ),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
            decoration: BoxDecoration(
              color: color.withValues(alpha: 0.12),
              borderRadius: BorderRadius.circular(20),
            ),
            child: Text(
              label,
              style: TextStyle(color: color, fontSize: 12, fontWeight: FontWeight.w600),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildExtensionAction() {
    final hasPending = _extensions.any((e) => e.isPending);
    return Padding(
      padding: const EdgeInsets.only(top: 4),
      child: CustomButton(
        text: hasPending
            ? 'Extension request pending approval'
            : 'Request Extension',
        onPressed: hasPending || _isRequesting ? null : _showExtensionSheet,
        isLoading: _isRequesting,
        isOutlined: true,
      ),
    );
  }

  Future<void> _showExtensionSheet() async {
    final requested = await showModalBottomSheet<int>(
      context: context,
      isScrollControlled: true,
      builder: (context) => _ExtensionRequestSheet(),
    );
    if (requested == null || !mounted) return;
    setState(() => _isRequesting = true);
    try {
      await _service.requestExtension(widget.tenancyId, days: requested);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Extension request submitted! The owner will review it.'),
            backgroundColor: AppColors.success,
          ),
        );
      }
      await _load();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(e.toString()), backgroundColor: AppColors.error),
        );
      }
    } finally {
      if (mounted) setState(() => _isRequesting = false);
    }
  }

  Widget _buildSummary(RentSchedule schedule) {
    final unpaid = schedule.items.where((i) => i.isPayable).toList();
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.primaryLight,
        borderRadius: BorderRadius.circular(16),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceAround,
        children: [
          _summaryItem('Paid', '${AppConstants.defaultCurrency}${schedule.paid.round()}', AppColors.success),
          _summaryItem('Due', '${AppConstants.defaultCurrency}${schedule.due.round()}', AppColors.error),
          _summaryItem('Months', '${unpaid.length} left', AppColors.primary),
        ],
      ),
    );
  }

  Widget _summaryItem(String label, String value, Color color) {
    return Column(
      children: [
        Text(
          value,
          style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold, color: color),
        ),
        const SizedBox(height: 4),
        Text(label, style: const TextStyle(color: AppColors.textSecondaryLight)),
      ],
    );
  }

  Widget _buildInstallmentCard(RentInstallment item, RentSchedule schedule) {
    final isPaying = _payingInstallmentId == item.id;
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Theme.of(context).cardTheme.color,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: Theme.of(context).dividerTheme.color ?? AppColors.borderLight),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                'Month ${item.month}',
                style: Theme.of(context).textTheme.titleSmall,
              ),
              _statusChip(item),
            ],
          ),
          const SizedBox(height: 8),
          Text(
            'Due ${Formatters.formatDate(item.dueDate)}',
            style: Theme.of(context).textTheme.bodySmall,
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Text(
                '${AppConstants.defaultCurrency}${item.amount.round()}',
                style: Theme.of(context).textTheme.titleMedium?.copyWith(
                      color: AppColors.primary,
                      fontWeight: FontWeight.bold,
                    ),
              ),
              if (item.lateFee > 0) ...[
                const SizedBox(width: 8),
                Text(
                  '+ ${AppConstants.defaultCurrency}${item.lateFee.round()} late fee',
                  style: const TextStyle(color: AppColors.error, fontSize: 13),
                ),
              ],
              const Spacer(),
              if (item.isPayable)
                CustomButton(
                  text: isPaying
                      ? 'Paying...'
                      : 'Pay ${AppConstants.defaultCurrency}${item.totalDue.round()}',
                  onPressed: isPaying ? null : () => _payInstallment(item),
                  isLoading: isPaying,
                  height: 38,
                ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _statusChip(RentInstallment item) {
    final (label, color) = switch (item.status) {
      'paid' => ('Paid', AppColors.success),
      'overdue' => ('Overdue', AppColors.error),
      'waived' => ('Waived', AppColors.textHintLight),
      _ => ('Pending', AppColors.warning),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        label,
        style: TextStyle(color: color, fontSize: 12, fontWeight: FontWeight.w600),
      ),
    );
  }
}

class _ExtensionRequestSheet extends StatefulWidget {
  @override
  State<_ExtensionRequestSheet> createState() => _ExtensionRequestSheetState();
}

class _ExtensionRequestSheetState extends State<_ExtensionRequestSheet> {
  int _days = 30;
  final TextEditingController _reason = TextEditingController();

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(
        left: 24,
        right: 24,
        top: 24,
        bottom: MediaQuery.of(context).viewInsets.bottom + 24,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Request Tenancy Extension',
              style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 4),
          Text(
            'Your owner will approve or reject this request.',
            style: Theme.of(context).textTheme.bodySmall,
          ),
          const SizedBox(height: 20),
          Row(
            children: [
              IconButton(
                onPressed: _days > 1 ? () => setState(() => _days--) : null,
                icon: const Icon(Icons.remove_circle_outline),
              ),
              Expanded(
                child: Text(
                  '$_days days',
                  textAlign: TextAlign.center,
                  style: Theme.of(context).textTheme.titleLarge,
                ),
              ),
              IconButton(
                onPressed: _days < 365 ? () => setState(() => _days++) : null,
                icon: const Icon(Icons.add_circle_outline),
              ),
            ],
          ),
          Slider(
            value: _days.toDouble(),
            min: 1,
            max: 365,
            divisions: 364,
            label: '$_days days',
            onChanged: (v) => setState(() => _days = v.round()),
          ),
          const SizedBox(height: 8),
          TextField(
            controller: _reason,
            maxLines: 3,
            decoration: const InputDecoration(
              hintText: 'Reason (optional)',
              border: OutlineInputBorder(),
            ),
          ),
          const SizedBox(height: 20),
          SizedBox(
            width: double.infinity,
            child: CustomButton(
              text: 'Submit Request',
              onPressed: () => Navigator.of(context).pop(_days),
            ),
          ),
        ],
      ),
    );
  }
}