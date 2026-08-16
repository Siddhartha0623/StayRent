class OwnerSubscription {
  final int id;
  final int ownerId;
  final int planId;
  final String planName;
  final double planPrice;
  final String startDate;
  final String endDate;
  final String status;
  final double paymentAmount;
  final String? paymentMethod;
  final String createdAt;

  OwnerSubscription({
    required this.id,
    required this.ownerId,
    required this.planId,
    required this.planName,
    required this.planPrice,
    required this.startDate,
    required this.endDate,
    required this.status,
    required this.paymentAmount,
    this.paymentMethod,
    required this.createdAt,
  });

  factory OwnerSubscription.fromJson(Map<String, dynamic> json) {
    return OwnerSubscription(
      id: json['id'] ?? 0,
      ownerId: json['owner_id'] ?? 0,
      planId: json['plan_id'] ?? 0,
      planName: json['plan_name'] ?? '',
      planPrice: double.tryParse(json['plan_price']?.toString() ?? '0') ?? 0,
      startDate: json['start_date'] ?? '',
      endDate: json['end_date'] ?? '',
      status: json['status'] ?? 'active',
      paymentAmount: double.tryParse(json['payment_amount']?.toString() ?? '0') ?? 0,
      paymentMethod: json['payment_method'],
      createdAt: json['created_at'] ?? '',
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'owner_id': ownerId,
    'plan_id': planId,
    'plan_name': planName,
    'start_date': startDate,
    'end_date': endDate,
    'status': status,
    'payment_amount': paymentAmount,
  };

  bool get isActive => status == 'active';
  bool get isPending => status == 'pending';

  int get daysRemaining {
    final end = DateTime.tryParse(endDate);
    if (end == null) return 0;
    final diff = end.difference(DateTime.now()).inDays;
    return diff > 0 ? diff : 0;
  }

  String get statusLabel {
    switch (status) {
      case 'active': return 'Active';
      case 'pending': return 'Pending Payment';
      case 'expired': return 'Expired';
      case 'cancelled': return 'Cancelled';
      default: return status;
    }
  }
}
