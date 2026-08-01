class ServiceRequest {
  final int id;
  final int studentId;
  final String studentName;
  final String? studentPhone;
  final int providerId;
  final int categoryId;
  final String categoryName;
  final int? propertyId;
  final String? propertyTitle;
  final String title;
  final String? description;
  final String scheduledDate;
  final String scheduledTime;
  final String status;
  final double serviceAmount;
  final double platformCommission;
  final double providerPayout;
  final DateTime createdAt;
  final DateTime? completedAt;
  final String? studentProfileImage;

  ServiceRequest({
    required this.id,
    required this.studentId,
    required this.studentName,
    this.studentPhone,
    required this.providerId,
    required this.categoryId,
    required this.categoryName,
    this.propertyId,
    this.propertyTitle,
    required this.title,
    this.description,
    required this.scheduledDate,
    required this.scheduledTime,
    required this.status,
    required this.serviceAmount,
    required this.platformCommission,
    required this.providerPayout,
    required this.createdAt,
    this.completedAt,
    this.studentProfileImage,
  });

  factory ServiceRequest.fromJson(Map<String, dynamic> json) {
    return ServiceRequest(
      id: json['id'] ?? 0,
      studentId: json['student'] ?? json['student_id'] ?? 0,
      studentName: json['student_name'] ?? 'Student',
      studentPhone: json['student_phone'],
      providerId: json['provider'] ?? json['provider_id'] ?? 0,
      categoryId: json['category'] ?? json['category_id'] ?? 0,
      categoryName: json['category_name'] ?? '',
      propertyId: json['property'] ?? json['property_id'],
      propertyTitle: json['property_title'],
      title: json['title'] ?? '',
      description: json['description'],
      scheduledDate: json['scheduled_date'] ?? '',
      scheduledTime: json['scheduled_time'] ?? '',
      status: json['status'] ?? 'pending',
      serviceAmount: (json['service_amount'] ?? 0).toDouble(),
      platformCommission: (json['platform_commission'] ?? 0).toDouble(),
      providerPayout: (json['provider_payout'] ?? 0).toDouble(),
      createdAt: json['created_at'] != null
          ? DateTime.parse(json['created_at'])
          : DateTime.now(),
      completedAt: json['completed_at'] != null
          ? DateTime.parse(json['completed_at'])
          : null,
      studentProfileImage: json['student_profile_image'],
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'student': studentId,
      'student_name': studentName,
      'student_phone': studentPhone,
      'provider': providerId,
      'category': categoryId,
      'category_name': categoryName,
      'property': propertyId,
      'property_title': propertyTitle,
      'title': title,
      'description': description,
      'scheduled_date': scheduledDate,
      'scheduled_time': scheduledTime,
      'status': status,
      'service_amount': serviceAmount,
      'platform_commission': platformCommission,
      'provider_payout': providerPayout,
      'created_at': createdAt.toIso8601String(),
      'completed_at': completedAt?.toIso8601String(),
      'student_profile_image': studentProfileImage,
    };
  }

  bool get isPending => status == 'pending';
  bool get isAccepted => status == 'accepted';
  bool get isInProgress => status == 'in_progress';
  bool get isCompleted => status == 'completed';
  bool get isCancelled => status == 'cancelled';
}
