class Complaint {
  final int id;
  final int userId;
  final String targetType;
  final int targetId;
  final String subject;
  final String message;
  final String status;
  final String? adminResponse;
  final DateTime createdAt;

  Complaint({
    required this.id,
    required this.userId,
    required this.targetType,
    required this.targetId,
    required this.subject,
    required this.message,
    required this.status,
    this.adminResponse,
    required this.createdAt,
  });

  factory Complaint.fromJson(Map<String, dynamic> json) {
    return Complaint(
      id: json['id'] is int ? json['id'] : int.parse(json['id'].toString()),
      userId: json['user_id'] is int ? json['user_id'] : int.parse(json['user_id'].toString()),
      targetType: json['target_type'] ?? '',
      targetId: json['target_id'] is int ? json['target_id'] : int.parse(json['target_id'].toString()),
      subject: json['subject'] ?? '',
      message: json['message'] ?? '',
      status: json['status'] ?? 'pending',
      adminResponse: json['admin_response'],
      createdAt: json['created_at'] != null
          ? DateTime.parse(json['created_at'].toString())
          : DateTime.now(),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'user_id': userId,
      'target_type': targetType,
      'target_id': targetId,
      'subject': subject,
      'message': message,
      'status': status,
      'admin_response': adminResponse,
      'created_at': createdAt.toIso8601String(),
    };
  }
}
