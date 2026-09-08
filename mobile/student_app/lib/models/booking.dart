class Booking {
  final String id;
  final String propertyId;
  final String propertyName;
  final String? propertyImage;
  final String userId;
  final String ownerName;
  final String status;
  final DateTime startDate;
  final DateTime endDate;
  final double totalAmount;
  final double monthlyRent;
  final int durationMonths;
  final String paymentPlan;
  final double depositAmount;
  final String? notes;
  final DateTime createdAt;

  Booking({
    required this.id,
    required this.propertyId,
    required this.propertyName,
    this.propertyImage,
    required this.userId,
    required this.ownerName,
    required this.status,
    required this.startDate,
    required this.endDate,
    required this.totalAmount,
    required this.monthlyRent,
    required this.durationMonths,
    this.paymentPlan = 'monthly',
    this.depositAmount = 0,
    this.notes,
    required this.createdAt,
  });

  factory Booking.fromJson(Map<String, dynamic> json) {
    final property = json['property'];
    final propertyMap = property is Map<String, dynamic> ? property : null;
    final student = json['student'];
    final studentMap = student is Map<String, dynamic> ? student : null;
    final owner = json['owner'];
    final ownerMap = owner is Map<String, dynamic> ? owner : null;
    return Booking(
      id: json['id']?.toString() ?? '',
      propertyId: json['property_id']?.toString() ?? propertyMap?['id']?.toString() ?? '',
      propertyName: json['property_name'] ?? propertyMap?['title'] ?? '',
      propertyImage: json['property_image'],
      userId: json['user_id']?.toString() ?? studentMap?['id']?.toString() ?? '',
      ownerName: json['owner_name'] ?? ownerMap?['name'] ?? '',
      status: json['status'] ?? 'pending',
      startDate: _parseDate(json['start_date']),
      endDate: _parseDate(json['end_date']),
      totalAmount: (json['total_amount'] ?? 0).toDouble(),
      monthlyRent: (json['rent_per_month'] ?? json['monthly_rent'] ?? 0).toDouble(),
      durationMonths: (json['num_months'] ?? json['duration_months'] ?? 1).toInt(),
      paymentPlan: json['payment_plan'] ?? 'monthly',
      depositAmount: (json['deposit_amount'] ?? 0).toDouble(),
      notes: json['notes'],
      createdAt: _parseDate(json['created_at']),
    );
  }

  static DateTime _parseDate(dynamic value) {
    if (value == null || value.toString().isEmpty) return DateTime.now();
    return DateTime.tryParse(value.toString()) ?? DateTime.now();
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'property_id': propertyId,
      'property_name': propertyName,
      'property_image': propertyImage,
      'user_id': userId,
      'owner_name': ownerName,
      'status': status,
      'start_date': startDate.toIso8601String(),
      'end_date': endDate.toIso8601String(),
      'total_amount': totalAmount,
      'monthly_rent': monthlyRent,
      'num_months': durationMonths,
      'payment_plan': paymentPlan,
      'deposit_amount': depositAmount,
      'notes': notes,
      'created_at': createdAt.toIso8601String(),
    };
  }

  bool get canCancel => status == 'pending' || status == 'confirmed';

  bool get isFullUpfront => paymentPlan == 'full_upfront';

  /// Amount to pay at checkout to start the tenancy:
  ///   monthly     -> first month rent + refundable deposit
  ///   full_upfront -> whole rent (months) + refundable deposit
  double get checkoutAmount =>
      isFullUpfront ? totalAmount + depositAmount : monthlyRent + depositAmount;

  String get planLabel => isFullUpfront ? 'Pay in Full' : 'Monthly';
}
