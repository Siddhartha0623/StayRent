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
    this.notes,
    required this.createdAt,
  });

  factory Booking.fromJson(Map<String, dynamic> json) {
    return Booking(
      id: json['id']?.toString() ?? '',
      propertyId: json['property_id']?.toString() ?? '',
      propertyName: json['property_name'] ?? '',
      propertyImage: json['property_image'],
      userId: json['user_id']?.toString() ?? '',
      ownerName: json['owner_name'] ?? '',
      status: json['status'] ?? 'pending',
      startDate: DateTime.parse(json['start_date']),
      endDate: DateTime.parse(json['end_date']),
      totalAmount: (json['total_amount'] ?? 0).toDouble(),
      monthlyRent: (json['monthly_rent'] ?? 0).toDouble(),
      durationMonths: json['duration_months'] ?? 1,
      notes: json['notes'],
      createdAt: DateTime.parse(json['created_at']),
    );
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
      'duration_months': durationMonths,
      'notes': notes,
      'created_at': createdAt.toIso8601String(),
    };
  }

  bool get canCancel => status == 'pending' || status == 'confirmed';
}
