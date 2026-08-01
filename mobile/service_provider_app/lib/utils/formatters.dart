import 'package:intl/intl.dart';

String formatCurrency(double amount) {
  final formatter = NumberFormat.currency(
    symbol: '₹',
    decimalDigits: 2,
  );
  return formatter.format(amount);
}

String formatCompactCurrency(double amount) {
  if (amount >= 1000000) {
    return '₹${(amount / 1000000).toStringAsFixed(1)}M';
  } else if (amount >= 1000) {
    return '₹${(amount / 1000).toStringAsFixed(1)}K';
  }
  return '₹${amount.toStringAsFixed(2)}';
}

String formatDate(DateTime date) {
  return DateFormat('MMM dd, yyyy').format(date);
}

String formatDateTime(DateTime date) {
  return DateFormat('MMM dd, yyyy • hh:mm a').format(date);
}

String formatDisplayDate(String dateString) {
  try {
    final date = DateTime.parse(dateString);
    return DateFormat('MMM dd, yyyy').format(date);
  } catch (_) {
    return dateString;
  }
}

String formatTimeAgo(DateTime dateTime) {
  final now = DateTime.now();
  final difference = now.difference(dateTime);

  if (difference.inSeconds < 60) {
    return 'Just now';
  } else if (difference.inMinutes < 60) {
    final minutes = difference.inMinutes;
    return '$minutes ${minutes == 1 ? 'min' : 'mins'} ago';
  } else if (difference.inHours < 24) {
    final hours = difference.inHours;
    return '$hours ${hours == 1 ? 'hour' : 'hours'} ago';
  } else if (difference.inDays < 7) {
    final days = difference.inDays;
    return '$days ${days == 1 ? 'day' : 'days'} ago';
  } else if (difference.inDays < 30) {
    final weeks = (difference.inDays / 7).floor();
    return '$weeks ${weeks == 1 ? 'week' : 'weeks'} ago';
  } else if (difference.inDays < 365) {
    final months = (difference.inDays / 30).floor();
    return '$months ${months == 1 ? 'month' : 'months'} ago';
  } else {
    final years = (difference.inDays / 365).floor();
    return '$years ${years == 1 ? 'year' : 'years'} ago';
  }
}

String formatTime(DateTime time) {
  return DateFormat('hh:mm a').format(time);
}

String formatShortDate(DateTime date) {
  return DateFormat('MMM dd').format(date);
}

String formatDayOfWeek(DateTime date) {
  return DateFormat('EEEE').format(date);
}
