import 'package:flutter/material.dart';
import '../config/theme.dart';

void showSnackBar(BuildContext context, String message, {bool isError = false}) {
  ScaffoldMessenger.of(context).showSnackBar(
    SnackBar(
      content: Text(message),
      backgroundColor: isError ? AppColors.error : AppColors.success,
      behavior: SnackBarBehavior.floating,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
      margin: const EdgeInsets.all(16),
    ),
  );
}

void showLoadingDialog(BuildContext context) {
  showDialog(
    context: context,
    barrierDismissible: false,
    builder: (context) => const Center(
      child: CircularProgressIndicator(),
    ),
  );
}

void hideLoadingDialog(BuildContext context) {
  Navigator.of(context, rootNavigator: true).pop();
}

String getInitials(String name) {
  if (name.isEmpty) return 'U';
  final parts = name.trim().split(' ');
  if (parts.length >= 2) {
    return '${parts[0][0]}${parts[1][0]}'.toUpperCase();
  }
  return parts[0][0].toUpperCase();
}

Color getCategoryColor(String category) {
  final name = category.toLowerCase();
  if (name.contains('plumb')) return const Color(0xFF3B82F6);
  if (name.contains('electric')) return const Color(0xFFF59E0B);
  if (name.contains('clean')) return const Color(0xFF10B981);
  if (name.contains('paint')) return const Color(0xFF8B5CF6);
  if (name.contains('carpent')) return const Color(0xFFEF4444);
  if (name.contains('hvac') || name.contains('ac')) return const Color(0xFF06B6D4);
  if (name.contains('landscap') || name.contains('garden')) return const Color(0xFF22C55E);
  if (name.contains('pest')) return const Color(0xFFA855F7);
  return AppColors.primary;
}

String getStatusLabel(String status) {
  switch (status) {
    case 'pending':
      return 'Pending';
    case 'accepted':
      return 'Accepted';
    case 'in_progress':
      return 'In Progress';
    case 'completed':
      return 'Completed';
    case 'cancelled':
      return 'Cancelled';
    case 'rejected':
      return 'Rejected';
    default:
      return status;
  }
}
