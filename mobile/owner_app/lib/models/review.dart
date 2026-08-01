class Review {
  final int id;
  final int propertyId;
  final String propertyName;
  final int studentId;
  final String studentName;
  final String? studentPhoto;
  final int rating;
  final String comment;
  final String? ownerReply;
  final String? repliedAt;
  final String createdAt;

  Review({
    required this.id,
    required this.propertyId,
    required this.propertyName,
    required this.studentId,
    required this.studentName,
    this.studentPhoto,
    required this.rating,
    required this.comment,
    this.ownerReply,
    this.repliedAt,
    required this.createdAt,
  });

  factory Review.fromJson(Map<String, dynamic> json) {
    return Review(
      id: json['id'] ?? 0,
      propertyId: json['property_id'] ?? 0,
      propertyName: json['property_name'] ?? '',
      studentId: json['student_id'] ?? 0,
      studentName: json['student_name'] ?? 'Student',
      studentPhoto: json['student_photo'],
      rating: json['rating'] ?? 0,
      comment: json['comment'] ?? '',
      ownerReply: json['owner_reply'],
      repliedAt: json['replied_at'],
      createdAt: json['created_at'] ?? '',
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'property_id': propertyId,
    'property_name': propertyName,
    'student_id': studentId,
    'student_name': studentName,
    'rating': rating,
    'comment': comment,
    'owner_reply': ownerReply,
  };

  bool get hasReply => ownerReply != null && ownerReply!.isNotEmpty;
}
