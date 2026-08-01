class ServiceReview {
  final int id;
  final int serviceRequestId;
  final String studentName;
  final int rating;
  final String comment;
  final DateTime createdAt;
  final String? studentProfileImage;
  final String? serviceTitle;

  ServiceReview({
    required this.id,
    required this.serviceRequestId,
    required this.studentName,
    required this.rating,
    required this.comment,
    required this.createdAt,
    this.studentProfileImage,
    this.serviceTitle,
  });

  factory ServiceReview.fromJson(Map<String, dynamic> json) {
    return ServiceReview(
      id: json['id'] ?? 0,
      serviceRequestId: json['service_request'] ?? json['service_request_id'] ?? 0,
      studentName: json['student_name'] ?? 'Student',
      rating: json['rating'] ?? 0,
      comment: json['comment'] ?? '',
      createdAt: json['created_at'] != null
          ? DateTime.parse(json['created_at'])
          : DateTime.now(),
      studentProfileImage: json['student_profile_image'],
      serviceTitle: json['service_title'],
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'service_request': serviceRequestId,
      'student_name': studentName,
      'rating': rating,
      'comment': comment,
      'created_at': createdAt.toIso8601String(),
    };
  }
}
