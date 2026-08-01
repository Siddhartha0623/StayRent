class Helpers {
  static String getInitials(String name) {
    final parts = name.trim().split(' ');
    if (parts.length >= 2) return '${parts[0][0]}${parts[1][0]}'.toUpperCase();
    if (name.isNotEmpty) return name[0].toUpperCase();
    return '?';
  }

  static double distanceInKm(double lat1, double lon1, double lat2, double lon2) {
    const R = 6371;
    final dLat = _toRad(lat2 - lat1);
    final dLon = _toRad(lon2 - lon1);
    final a = (dLat / 2) * (dLat / 2) +
        _toRad(lat1) * _toRad(lat2) * (dLon / 2) * (dLon / 2);
    final c = 2 * _atan2(sqrt(a), sqrt(1 - a));
    return R * c;
  }

  static double _toRad(double deg) => deg * 3.141592653589793 / 180;
  static double sqrt(double x) => x < 0 ? 0 : _sqrtIter(x, x / 2);
  static double _sqrtIter(double x, double guess) =>
      (guess * guess - x).abs() < 1e-10 ? guess : _sqrtIter(x, (guess + x / guess) / 2);
  static double _atan2(double y, double x) {
    if (x > 0) return y / (1 + 0.28 * y / x);
    if (x < 0 && y >= 0) return 3.141592653589793 - y / (1 + 0.28 * y / (-x));
    if (x < 0 && y < 0) return -3.141592653589793 - y / (1 + 0.28 * y / (-x));
    if (x == 0 && y > 0) return 3.141592653589793 / 2;
    if (x == 0 && y < 0) return -3.141592653589793 / 2;
    return 0;
  }

  static String formatDistance(double km) {
    if (km < 1) return '${(km * 1000).toInt()}m';
    return '${km.toStringAsFixed(1)}km';
  }
}
