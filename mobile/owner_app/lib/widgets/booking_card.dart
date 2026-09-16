import 'package:flutter/material.dart';
import '../config/theme.dart';

class BookingCard extends StatelessWidget {
  final String studentName;
  final String propertyTitle;
  final String? startDate;
  final String? endDate;
  final double amount;
  final String status;
  final VoidCallback? onAccept;
  final VoidCallback? onReject;

  const BookingCard({
    super.key,
    required this.studentName,
    required this.propertyTitle,
    this.startDate,
    this.endDate,
    required this.amount,
    required this.status,
    this.onAccept,
    this.onReject,
  });

  @override
  Widget build(BuildContext context) {
    Color statusColor;
    switch (status) {
      case 'pending': statusColor = AppColors.warning; break;
      case 'confirmed': statusColor = AppColors.secondary; break;
      case 'completed': statusColor = AppColors.primary; break;
      default: statusColor = AppColors.error;
    }
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                CircleAvatar(
                  backgroundColor: AppColors.primary.withValues(alpha: 0.1),
                  child: Text(studentName.isNotEmpty ? studentName[0].toUpperCase() : '?',
                    style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.bold)),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(studentName, style: const TextStyle(fontWeight: FontWeight.w600)),
                      Text(propertyTitle, style: TextStyle(fontSize: 13, color: AppColors.grey)),
                    ],
                  ),
                ),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                  decoration: BoxDecoration(
                    color: statusColor.withValues(alpha: 0.1),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Text(status.toUpperCase(),
                    style: TextStyle(color: statusColor, fontWeight: FontWeight.w600, fontSize: 11)),
                ),
              ],
            ),
            const SizedBox(height: 12),
            Text('₹${amount.toStringAsFixed(0)}',
              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18, color: AppColors.primary)),
            if (status == 'pending' && onAccept != null) ...[
              const SizedBox(height: 12),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton(
                      onPressed: onReject,
                      style: OutlinedButton.styleFrom(foregroundColor: AppColors.error),
                      child: const Text('Reject'),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(child: ElevatedButton(onPressed: onAccept, child: const Text('Accept'))),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }
}
