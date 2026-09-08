class ServiceRequest {
  final String id;
  final String title;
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
  final String? address;
  final DateTime createdAt;

  ServiceRequest({
    required this.id,
    this.title = '',
    this.providerId = '',
    this.providerName = '',
    this.categoryName = '',
    this.userId = '',
    this.userName = '',
    required this.status,
    required this.description,
    required this.serviceDate,
    this.serviceTime,
    this.notes,
    this.amount,
    this.address,
    required this.createdAt,
  });

  factory ServiceRequest.fromJson(Map<String, dynamic> json) {
    final category = json['category'];
    final categoryMap = category is Map<String, dynamic> ? category : null;
    final rawDate = json['scheduled_date'] ?? json['service_date'];
    final rawCreated = json['created_at'];
    DateTime serviceDate;
    try {
      serviceDate = rawDate != null ? DateTime.parse(rawDate.toString()) : DateTime.now();
    } catch (_) {
      serviceDate = DateTime.now();
    }
    DateTime createdAt;
    try {
      createdAt = rawCreated != null ? DateTime.parse(rawCreated.toString()) : DateTime.now();
    } catch (_) {
      createdAt = DateTime.now();
    }
    return ServiceRequest(
      id: json['id']?.toString() ?? '',
      title: json['title'] ?? '',
      providerId: json['provider_id']?.toString() ?? '',
      providerName: json['provider_name'] ?? json['provider_business'] ?? '',
      categoryName: categoryMap?['name']?.toString() ?? json['category_name'] ?? '',
      userId: json['user_id']?.toString() ?? json['student_id']?.toString() ?? '',
      userName: json['user_name'] ?? json['student_name'] ?? '',
      status: json['status'] ?? 'pending',
      description: json['description'] ?? '',
      serviceDate: serviceDate,
      serviceTime: json['scheduled_time'] ?? json['service_time'],
      notes: json['notes'],
      amount: (json['service_amount'] ?? json['amount'])?.toDouble(),
      address: json['address'],
      createdAt: createdAt,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'title': title,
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
      'address': address,
      'created_at': createdAt.toIso8601String(),
    };
  }

  bool get canCancel => status == 'pending' || status == 'accepted';
}
