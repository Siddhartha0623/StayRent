import 'package:intl/intl.dart';

class Formatters {
  Formatters._();

  static final currencyFormat = NumberFormat.currency(
    locale: 'en_IN',
    symbol: '₹',
    decimalDigits: 0,
  );

  static final currencyDecimalFormat = NumberFormat.currency(
    locale: 'en_IN',
    symbol: '₹',
    decimalDigits: 2,
  );

  static final dateFormat = DateFormat('dd MMM yyyy');
  static final dateTimeFormat = DateFormat('dd MMM yyyy, hh:mm a');
  static final timeFormat = DateFormat('hh:mm a');
  static final dayFormat = DateFormat('EEEE');
  static final shortDateFormat = DateFormat('dd/MM/yyyy');
  static final monthYearFormat = DateFormat('MMM yyyy');

  static String formatCurrency(double amount) {
    return currencyFormat.format(amount);
  }

  static String formatDate(DateTime date) {
    return dateFormat.format(date);
  }

  static String formatDateTime(DateTime date) {
    return dateTimeFormat.format(date);
  }

  static String formatTime(DateTime date) {
    return timeFormat.format(date);
  }

  static String formatShortDate(DateTime date) {
    return shortDateFormat.format(date);
  }

  static String timeAgo(DateTime dateTime) {
    final now = DateTime.now();
    final diff = now.difference(dateTime);

    if (diff.inSeconds < 60) return 'Just now';
    if (diff.inMinutes < 60) return '${diff.inMinutes}m ago';
    if (diff.inHours < 24) return '${diff.inHours}h ago';
    if (diff.inDays < 7) return '${diff.inDays}d ago';
    if (diff.inDays < 30) return '${(diff.inDays / 7).floor()}w ago';
    if (diff.inDays < 365) return '${(diff.inDays / 30).floor()}mo ago';
    return '${(diff.inDays / 365).floor()}y ago';
  }
}
