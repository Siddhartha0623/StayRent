import 'dart:math';

class Helpers {
  Helpers._();

  static double calculateDistance(
    double lat1, double lon1,
    double lat2, double lon2,
  ) {
    const R = 6371;
    final dLat = _toRad(lat2 - lat1);
    final dLon = _toRad(lon2 - lon1);
    final a = sin(dLat / 2) * sin(dLat / 2) +
        cos(_toRad(lat1)) * cos(_toRad(lat2)) *
        sin(dLon / 2) * sin(dLon / 2);
    final c = 2 * atan2(sqrt(a), sqrt(1 - a));
    return R * c;
  }

  static double _toRad(double deg) => deg * pi / 180;

  static String formatDistance(double km) {
    if (km < 1) {
      return '${(km * 1000).round()} m';
    }
    return '${km.toStringAsFixed(1)} km';
  }

  static String getRoomTypeIcon(String type) {
    switch (type.toLowerCase()) {
      case 'single':
        return '🛏️';
      case 'double':
        return '🛏️🛏️';
      case 'triple':
        return '🛏️🛏️🛏️';
      case 'shared':
        return '👥';
      case 'studio':
        return '🏠';
      default:
        return '🏠';
    }
  }

  static String getPropertyTypeIcon(String type) {
    switch (type.toLowerCase()) {
      case 'pg':
        return '🏨';
      case 'hostel':
        return '🏫';
      case 'apartment':
        return '🏢';
      case 'house':
        return '🏡';
      case 'room':
        return '🚪';
      default:
        return '🏠';
    }
  }

  static String getStatusColor(String status) {
    switch (status.toLowerCase()) {
      case 'pending':
        return 'warning';
      case 'confirmed':
      case 'accepted':
        return 'info';
      case 'active':
      case 'ongoing':
        return 'primary';
      case 'completed':
      case 'approved':
        return 'success';
      case 'cancelled':
      case 'rejected':
        return 'error';
      default:
        return 'info';
    }
  }

  static String getServiceTypeIcon(String type) {
    switch (type.toLowerCase()) {
      case 'plumber':
        return '🔧';
      case 'electrician':
        return '⚡';
      case 'cleaning':
        return '🧹';
      case 'painting':
        return '🎨';
      case 'carpenter':
        return '🪚';
      case 'ac repair':
      case 'ac':
        return '❄️';
      case 'pest control':
        return '🐛';
      default:
        return '🔧';
    }
  }
}
