class ServiceRequest {
  final String id;
  final String providerId;
  final String providerName;
  final String categoryName;
  final String userId;
  final String userName;
  final String status;
  final String description;
  final DateTime serviceDate;
  final String? serviceTime;
  final String? notes;
  final double? amount;
  final DateTime createdAt;

  ServiceRequest({
    required this.id,
    required this.providerId,
    required this.providerName,
    required this.categoryName,
    required this.userId,
    required this.userName,
    required this.status,
    required this.description,
    required this.serviceDate,
    this.serviceTime,
    this.notes,
    this.amount,
    required this.createdAt,
  });

  factory ServiceRequest.fromJson(Map<String, dynamic> json) {
    return ServiceRequest(
      id: json['id']?.toString() ?? '',
      providerId: json['provider_id']?.toString() ?? '',
      providerName: json['provider_name'] ?? '',
      categoryName: json['category_name'] ?? '',
      userId: json['user_id']?.toString() ?? '',
      userName: json['user_name'] ?? '',
      status: json['status'] ?? 'pending',
      description: json['description'] ?? '',
      serviceDate: DateTime.parse(json['service_date']),
      serviceTime: json['service_time'],
      notes: json['notes'],
      amount: json['amount']?.toDouble(),
      createdAt: DateTime.parse(json['created_at']),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'provider_id': providerId,
      'provider_name': providerName,
      'category_name': categoryName,
      'user_id': userId,
      'user_name': userName,
      'status': status,
      'description': description,
      'service_date': serviceDate.toIso8601String(),
      'service_time': serviceTime,
      'notes': notes,
      'amount': amount,
      'created_at': createdAt.toIso8601String(),
    };
  }

  bool get canCancel => status == 'pending' || status == 'accepted';
}
