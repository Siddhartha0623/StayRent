import 'package:flutter/material.dart';
import '../config/theme.dart';

class BadgeWidget extends StatelessWidget {
  final String text;
  final Color? backgroundColor;
  final Color? textColor;
  final double? fontSize;
  final EdgeInsetsGeometry? padding;

  const BadgeWidget({
    super.key,
    required this.text,
    this.backgroundColor,
    this.textColor,
    this.fontSize,
    this.padding,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: padding ?? const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: backgroundColor ?? AppColors.primary,
        borderRadius: BorderRadius.circular(6),
      ),
      child: Text(
        text,
        style: TextStyle(
          color: textColor ?? Colors.white,
          fontSize: fontSize ?? 11,
          fontWeight: FontWeight.w600,
        ),
      ),
    );
  }
}

class PropertyBadgeWidget extends StatelessWidget {
  final String text;
  final Color color;

  const PropertyBadgeWidget({
    super.key,
    required this.text,
    this.color = AppColors.primary,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.9),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(
        text,
        style: const TextStyle(
          color: Colors.white,
          fontSize: 11,
          fontWeight: FontWeight.w600,
        ),
      ),
    );
  }
}

class StatusBadge extends StatelessWidget {
  final String status;

  const StatusBadge({super.key, required this.status});

  @override
  Widget build(BuildContext context) {
    final (color, label) = _getStatusInfo(status);
    return BadgeWidget(
      text: label,
      backgroundColor: color.withValues(alpha: 0.1),
      textColor: color,
    );
  }

  (Color, String) _getStatusInfo(String status) {
    switch (status.toLowerCase()) {
      case 'pending':
        return (AppColors.warning, 'Pending');
      case 'confirmed':
        return (AppColors.info, 'Confirmed');
      case 'active':
        return (AppColors.primary, 'Active');
      case 'completed':
        return (AppColors.success, 'Completed');
      case 'cancelled':
        return (AppColors.error, 'Cancelled');
      case 'rejected':
        return (AppColors.error, 'Rejected');
      case 'accepted':
        return (AppColors.info, 'Accepted');
      default:
        return (AppColors.info, status);
    }
  }
}
