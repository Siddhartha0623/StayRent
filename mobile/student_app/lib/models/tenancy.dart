class Tenancy {
  final int id;
  final int bookingId;
  final Map<String, dynamic>? property;
  final String paymentPlan;
  final String status;
  final DateTime startDate;
  final DateTime endDate;
  final int numMonths;
  final double rentPerMonth;
  final double depositAmount;
  final double totalRent;
  final double rentPaid;
  final double rentDue;

  Tenancy({
    required this.id,
    required this.bookingId,
    this.property,
    required this.paymentPlan,
    required this.status,
    required this.startDate,
    required this.endDate,
    required this.numMonths,
    required this.rentPerMonth,
    required this.depositAmount,
    required this.totalRent,
    required this.rentPaid,
    required this.rentDue,
  });

  factory Tenancy.fromJson(Map<String, dynamic> json) {
    return Tenancy(
      id: (json['id'] ?? 0).toInt(),
      bookingId: (json['booking_id'] ?? 0).toInt(),
      property: json['property'] is Map<String, dynamic>
          ? Map<String, dynamic>.from(json['property'])
          : null,
      paymentPlan: json['payment_plan'] ?? 'monthly',
      status: json['status'] ?? 'active',
      startDate: _parseDate(json['start_date']),
      endDate: _parseDate(json['end_date']),
      numMonths: (json['num_months'] ?? 1).toInt(),
      rentPerMonth: (json['rent_per_month'] ?? 0).toDouble(),
      depositAmount: (json['deposit_amount'] ?? 0).toDouble(),
      totalRent: (json['total_rent'] ?? 0).toDouble(),
      rentPaid: (json['rent_paid'] ?? 0).toDouble(),
      rentDue: (json['rent_due'] ?? 0).toDouble(),
    );
  }

  static DateTime _parseDate(dynamic value) {
    if (value == null || value.toString().isEmpty) return DateTime.now();
    return DateTime.tryParse(value.toString()) ?? DateTime.now();
  }

  String get propertyTitle =>
      (property?['title'] as String?) ?? 'Property #$id';

  bool get isFullUpfront => paymentPlan == 'full_upfront';

  String get planLabel => isFullUpfront ? 'Pay in Full' : 'Monthly';

  /// Remaining rent to pay for the whole agreement.
  double get outstanding =>
      isFullUpfront ? (totalRent - rentPaid) : (totalRent - rentPaid);

  double get paymentPercent =>
      totalRent <= 0 ? 0 : (rentPaid / totalRent * 100).clamp(0, 100);
}

class RentInstallment {
  final int id;
  final int month;
  final DateTime dueDate;
  final double amount;
  final double lateFee;
  final double totalDue;
  final String status;
  final double? paidAmount;
  final DateTime? paidAt;

  RentInstallment({
    required this.id,
    required this.month,
    required this.dueDate,
    required this.amount,
    required this.lateFee,
    required this.totalDue,
    required this.status,
    this.paidAmount,
    this.paidAt,
  });

  factory RentInstallment.fromJson(Map<String, dynamic> json) {
    return RentInstallment(
      id: (json['id'] ?? 0).toInt(),
      month: (json['month'] ?? json['month_number'] ?? 0).toInt(),
      dueDate: Tenancy._parseDate(json['due_date']),
      amount: (json['amount'] ?? 0).toDouble(),
      lateFee: (json['late_fee'] ?? 0).toDouble(),
      totalDue: (json['total_due'] ?? 0).toDouble(),
      status: json['status'] ?? 'pending',
      paidAmount: json['paid_amount'] != null ? (json['paid_amount'] as num).toDouble() : null,
      paidAt: json['paid_at'] != null ? DateTime.tryParse(json['paid_at'].toString()) : null,
    );
  }

  bool get isPaid => status == 'paid';
  bool get isPayable => status == 'pending' || status == 'overdue';
  bool get isOverdue => status == 'overdue';
}

class RentSchedule {
  final int tenancyId;
  final double paid;
  final double due;
  final List<RentInstallment> items;

  RentSchedule({
    required this.tenancyId,
    required this.paid,
    required this.due,
    required this.items,
  });
}

class TenancyExtension {
  final int id;
  final int requestedDays;
  final DateTime? newEndDate;
  final String? reason;
  final String status;

  TenancyExtension({
    required this.id,
    required this.requestedDays,
    this.newEndDate,
    this.reason,
    required this.status,
  });

  factory TenancyExtension.fromJson(Map<String, dynamic> json) {
    return TenancyExtension(
      id: (json['id'] ?? 0).toInt(),
      requestedDays: (json['requested_days'] ?? 0).toInt(),
      newEndDate: json['new_end_date'] != null
          ? DateTime.tryParse(json['new_end_date'].toString())
          : null,
      reason: json['reason'] as String?,
      status: json['status'] ?? 'requested',
    );
  }

  bool get isPending => status == 'requested';

  String get statusLabel {
    switch (status) {
      case 'approved':
        return 'Approved';
      case 'rejected':
        return 'Rejected';
      default:
        return 'Pending';
    }
  }
}