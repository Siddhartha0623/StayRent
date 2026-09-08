import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../config/theme.dart';
import '../../config/constants.dart';
import '../../models/booking.dart';
import '../../services/booking_service.dart';
import '../../services/razorpay_service.dart';
import '../../utils/formatters.dart';
import '../../widgets/custom_button.dart';

class PaymentScreen extends ConsumerStatefulWidget {
  final Booking booking;
  final double amount;
  final String kind;

  const PaymentScreen({
    super.key,
    required this.booking,
    required this.amount,
    this.kind = 'tenancy',
  });

  @override
  ConsumerState<PaymentScreen> createState() => _PaymentScreenState();
}

class _PaymentScreenState extends ConsumerState<PaymentScreen> {
  final BookingService _service = BookingService();
  String _selectedMethod = 'UPI';
  bool _isProcessing = false;

  static const List<Map<String, dynamic>> _paymentMethods = [
    {'id': 'UPI', 'icon': Icons.account_balance_wallet, 'label': 'UPI'},
    {'id': 'Card', 'icon': Icons.credit_card, 'label': 'Card'},
    {'id': 'Cash', 'icon': Icons.money, 'label': 'Cash'},
    {'id': 'Wallet', 'icon': Icons.account_balance, 'label': 'Wallet'},
  ];

  Future<void> _processPayment() async {
    setState(() => _isProcessing = true);
    final RazorpayService rzp = RazorpayService();
    try {
      final bookingId = int.parse(widget.booking.id);

      // 1. Server-side payment order - the amount is computed on the server.
      final order = await _service.createPaymentOrder(bookingId, kind: widget.kind);

      if (order['gateway'] == 'manual') {
        // Dev/test only: confirm through the manual driver (runs the same
        // verified capture the signed webhook would run).
        await _service.confirmPayment(
          paymentOrderId: order['payment_order_id'] as int,
          paymentMethod: _selectedMethod.toLowerCase(),
        );
        await _service.pollPaymentStatus(order['payment_order_id'] as int, widget.booking.id);
      } else {
        // 2. Open the gateway checkout with the order id we were issued.
        await rzp.checkout(
          key: order['key_id'] as String,
          orderId: order['gateway_order_id'] as String,
          amountPaise: (order['amount'] as num).toDouble().round() * 100,
          currency: order['currency'] as String,
          description: 'Booking ${widget.booking.id}',
        );
        // 3. Wait for the signed webhook to settle the order.
        await _service.pollPaymentStatus(order['payment_order_id'] as int, widget.booking.id);
      }

      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Payment successful!'),
            backgroundColor: AppColors.success,
          ),
        );
        context.pop();
      }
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
    }
    if (mounted) setState(() => _isProcessing = false);
  }

  @override
  Widget build(BuildContext context) {
    final booking = widget.booking;

    return Scaffold(
      appBar: AppBar(title: const Text('Payment')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: AppColors.surfaceLight,
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: AppColors.borderLight),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Booking Summary', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
                  const SizedBox(height: 12),
                  _summaryRow('Property', booking.propertyName),
                  const SizedBox(height: 8),
                  _summaryRow('Duration', '${Formatters.formatDate(booking.startDate)} - ${Formatters.formatDate(booking.endDate)}'),
                  const SizedBox(height: 8),
                  _summaryRow('Monthly Rent', '${AppConstants.defaultCurrency}${booking.monthlyRent.round()}'),
                  const SizedBox(height: 8),
                  _summaryRow('Payment Plan', booking.planLabel),
                  const SizedBox(height: 8),
                  if (booking.depositAmount > 0)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: _summaryRow('Refundable Deposit', '${AppConstants.defaultCurrency}${booking.depositAmount.round()}'),
                    ),
                  const Divider(height: 24),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      const Text('Total Amount', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
                      Text(
                        '${AppConstants.defaultCurrency}${widget.amount.round()}',
                        style: const TextStyle(fontSize: 20, fontWeight: FontWeight.bold, color: AppColors.primary),
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 24),
            const Text('Payment Method', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
            const SizedBox(height: 12),
            ..._paymentMethods.map((method) {
              final isSelected = _selectedMethod == method['id'];
              return GestureDetector(
                onTap: () => setState(() => _selectedMethod = method['id']),
                child: Container(
                  margin: const EdgeInsets.only(bottom: 10),
                  padding: const EdgeInsets.all(16),
                  decoration: BoxDecoration(
                    color: isSelected ? AppColors.primaryLight.withValues(alpha: 0.1) : AppColors.surfaceLight,
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(
                      color: isSelected ? AppColors.primary : AppColors.borderLight,
                      width: isSelected ? 2 : 1,
                    ),
                  ),
                  child: Row(
                    children: [
                      Icon(method['icon'] as IconData, color: isSelected ? AppColors.primary : AppColors.textSecondaryLight),
                      const SizedBox(width: 12),
                      Text(method['label'] as String, style: TextStyle(fontSize: 16, fontWeight: isSelected ? FontWeight.w600 : FontWeight.normal)),
                      const Spacer(),
                      if (isSelected)
                        const Icon(Icons.check_circle, color: AppColors.primary),
                    ],
                  ),
                ),
              );
            }),
            const SizedBox(height: 24),
            SizedBox(
              width: double.infinity,
              child: CustomButton(
                text: 'Pay Now ${AppConstants.defaultCurrency}${widget.amount.round()}',
                isLoading: _isProcessing,
                onPressed: _processPayment,
                icon: Icons.lock,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _summaryRow(String label, String value) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Text(label, style: const TextStyle(color: AppColors.textSecondaryLight)),
        Text(value, style: const TextStyle(fontWeight: FontWeight.w500)),
      ],
    );
  }
}
