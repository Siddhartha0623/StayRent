class Booking {
  final int id;
  final int propertyId;
  final String propertyTitle;
  final int studentId;
  final String studentName;
  final String? studentPhone;
  final String? studentPhoto;
  final String? startDate;
  final String? endDate;
  final String status;
  final double totalAmount;
  final String? notes;
  final String createdAt;
  final String updatedAt;

  Booking({
    required this.id,
    required this.propertyId,
    required this.propertyTitle,
    required this.studentId,
    required this.studentName,
    this.studentPhone,
    this.studentPhoto,
    this.startDate,
    this.endDate,
    required this.status,
    required this.totalAmount,
    this.notes,
    required this.createdAt,
    required this.updatedAt,
  });

  factory Booking.fromJson(Map<String, dynamic> json) {
    final property = json['property'];
    final propertyMap = property is Map<String, dynamic> ? property : null;
    final student = json['student'];
    final studentMap = student is Map<String, dynamic> ? student : null;
    return Booking(
      id: json['id'] ?? 0,
      propertyId: json['property_id'] ?? propertyMap?['id'] ?? 0,
      propertyTitle: json['property_title'] ?? propertyMap?['title'] ?? '',
      studentId: json['student_id'] ?? studentMap?['id'] ?? 0,
      studentName: json['student_name'] ?? studentMap?['name'] ?? 'Student',
      studentPhone: json['student_phone'] ?? studentMap?['phone'],
      studentPhoto: json['student_photo'] ?? studentMap?['photo'],
      startDate: json['start_date'],
      endDate: json['end_date'],
      status: json['status'] ?? 'pending',
      totalAmount: double.tryParse(json['total_amount'].toString()) ?? 0,
      notes: json['notes'],
      createdAt: json['created_at'] ?? '',
      updatedAt: json['updated_at'] ?? '',
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'property_id': propertyId,
    'property_title': propertyTitle,
    'student_id': studentId,
    'student_name': studentName,
    'status': status,
    'total_amount': totalAmount,
    'notes': notes,
  };

  String get statusLabel {
    switch (status) {
      case 'pending': return 'Pending';
      case 'confirmed': return 'Confirmed';
      case 'cancelled': return 'Cancelled';
      case 'completed': return 'Completed';
      default: return status;
    }
  }
}
