class EarningsSummary {
  final double totalEarnings;
  final double thisMonth;
  final double thisWeek;
  final double pendingPayout;
  final int completedServices;

  const EarningsSummary({
    required this.totalEarnings,
    required this.thisMonth,
    required this.thisWeek,
    required this.pendingPayout,
    required this.completedServices,
  });

  factory EarningsSummary.fromJson(Map<String, dynamic> json) {
    return EarningsSummary(
      totalEarnings: (json['total_earnings'] ?? 0).toDouble(),
      thisMonth: (json['this_month'] ?? 0).toDouble(),
      thisWeek: (json['this_week'] ?? 0).toDouble(),
      pendingPayout: (json['pending_payout'] ?? 0).toDouble(),
      completedServices: json['completed_services'] ?? 0,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'total_earnings': totalEarnings,
      'this_month': thisMonth,
      'this_week': thisWeek,
      'pending_payout': pendingPayout,
      'completed_services': completedServices,
    };
  }

  factory EarningsSummary.empty() {
    return EarningsSummary(
      totalEarnings: 0,
      thisMonth: 0,
      thisWeek: 0,
      pendingPayout: 0,
      completedServices: 0,
    );
  }
}

class EarningsEntry {
  final int id;
  final String serviceTitle;
  final String studentName;
  final double amount;
  final double commission;
  final double payout;
  final String status;
  final DateTime completedAt;

  EarningsEntry({
    required this.id,
    required this.serviceTitle,
    required this.studentName,
    required this.amount,
    required this.commission,
    required this.payout,
    required this.status,
    required this.completedAt,
  });

  factory EarningsEntry.fromJson(Map<String, dynamic> json) {
    return EarningsEntry(
      id: json['id'] ?? 0,
      serviceTitle: json['service_title'] ?? '',
      studentName: json['student_name'] ?? 'Student',
      amount: (json['amount'] ?? 0).toDouble(),
      commission: (json['commission'] ?? 0).toDouble(),
      payout: (json['payout'] ?? 0).toDouble(),
      status: json['status'] ?? 'pending',
      completedAt: json['completed_at'] != null
          ? DateTime.parse(json['completed_at'])
          : DateTime.now(),
    );
  }
}
