class OwnerTenancy {
  final int id;
  final int bookingId;
  final Map<String, dynamic>? property;
  final Map<String, dynamic>? student;
  final String paymentPlan;
  final String status;
  final DateTime? startDate;
  final DateTime? endDate;
  final int numMonths;
  final double rentPerMonth;
  final double depositAmount;
  final double totalRent;
  final double rentPaid;
  final double rentDue;
  final int? currentInstallmentId;
  final List<RentInstallment> schedule;
  final List<TenancySettlement> settlements;
  final List<PaymentExtension> extensions;

  OwnerTenancy({
    required this.id,
    required this.bookingId,
    this.property,
    this.student,
    required this.paymentPlan,
    required this.status,
    this.startDate,
    this.endDate,
    required this.numMonths,
    required this.rentPerMonth,
    required this.depositAmount,
    required this.totalRent,
    required this.rentPaid,
    required this.rentDue,
    this.currentInstallmentId,
    this.schedule = const [],
    this.settlements = const [],
    this.extensions = const [],
  });

  factory OwnerTenancy.fromJson(Map<String, dynamic> json) {
    return OwnerTenancy(
      id: (json['id'] ?? 0).toInt(),
      bookingId: (json['booking_id'] ?? 0).toInt(),
      property: json['property'] is Map<String, dynamic>
          ? Map<String, dynamic>.from(json['property'])
          : null,
      student: json['student'] is Map<String, dynamic>
          ? Map<String, dynamic>.from(json['student'])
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
      currentInstallmentId: json['current_installment_id'] != null
          ? (json['current_installment_id'] as num).toInt()
          : null,
      schedule: json['schedule'] is List
          ? (json['schedule'] as List).map((e) => RentInstallment.fromJson(e)).toList()
          : const [],
      settlements: json['settlements'] is List
          ? (json['settlements'] as List).map((e) => TenancySettlement.fromJson(e)).toList()
          : const [],
      extensions: json['extensions'] is List
          ? (json['extensions'] as List).map((e) => PaymentExtension.fromJson(e)).toList()
          : const [],
    );
  }

  static DateTime? _parseDate(dynamic value) {
    if (value == null || value.toString().isEmpty) return null;
    return DateTime.tryParse(value.toString());
  }

  String get propertyTitle => (property?['title'] as String?) ?? 'Property #$id';
  String get propertyCity => (property?['city'] as String?) ?? '';
  String get studentName => (student?['name'] as String?) ?? 'Student';
  String? get studentPhone => student?['phone'] as String?;

  bool get isFullUpfront => paymentPlan == 'full_upfront';
  String get planLabel => isFullUpfront ? 'Pay in Full' : 'Monthly';

  double get paymentPercent =>
      totalRent <= 0 ? 0 : (rentPaid / totalRent * 100).clamp(0, 100);

  bool get hasUnpaidRent => schedule.any((i) => i.isPayable);
}

class RentInstallment {
  final int id;
  final int month;
  final DateTime? dueDate;
  final double amount;
  final double lateFee;
  final String status;
  final double? paidAmount;
  final DateTime? paidAt;

  RentInstallment({
    required this.id,
    required this.month,
    this.dueDate,
    required this.amount,
    required this.lateFee,
    required this.status,
    this.paidAmount,
    this.paidAt,
  });

  factory RentInstallment.fromJson(Map<String, dynamic> json) {
    return RentInstallment(
      id: (json['id'] ?? 0).toInt(),
      month: (json['month'] ?? json['month_number'] ?? 0).toInt(),
      dueDate: OwnerTenancy._parseDate(json['due_date']),
      amount: (json['amount'] ?? 0).toDouble(),
      lateFee: (json['late_fee'] ?? 0).toDouble(),
      status: json['status'] ?? 'pending',
      paidAmount: json['paid_amount'] != null ? (json['paid_amount'] as num).toDouble() : null,
      paidAt: json['paid_at'] != null ? DateTime.tryParse(json['paid_at'].toString()) : null,
    );
  }

  double get totalDue => amount + lateFee;
  bool get isPaid => status == 'paid';
  bool get isPayable => status == 'pending' || status == 'overdue';
  bool get isOverdue => status == 'overdue';
}

class TenancySettlement {
  final int id;
  final String type;
  final String direction;
  final double amount;
  final String? note;
  final int? createdBy;
  final DateTime? createdAt;

  TenancySettlement({
    required this.id,
    required this.type,
    required this.direction,
    required this.amount,
    this.note,
    this.createdBy,
    this.createdAt,
  });

  factory TenancySettlement.fromJson(Map<String, dynamic> json) {
    return TenancySettlement(
      id: (json['id'] ?? 0).toInt(),
      type: json['type'] ?? 'adjustment',
      direction: json['direction'] ?? 'debit',
      amount: (json['amount'] ?? 0).toDouble(),
      note: json['note'] as String?,
      createdBy: json['created_by'] != null ? (json['created_by'] as num).toInt() : null,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
    );
  }

  bool get isCredit => direction == 'credit';
  String get typeLabel {
    switch (type) {
      case 'security_deposit':
        return 'Security Deposit';
      case 'late_fee':
        return 'Late Fee';
      default:
        return 'Adjustment';
    }
  }
}

class PaymentExtension {
  final int id;
  final int requestedDays;
  final DateTime? newEndDate;
  final String? reason;
  final String status;
  final int? requestedBy;
  final int? reviewedBy;
  final DateTime? reviewedAt;
  final DateTime? createdAt;

  PaymentExtension({
    required this.id,
    required this.requestedDays,
    this.newEndDate,
    this.reason,
    required this.status,
    this.requestedBy,
    this.reviewedBy,
    this.reviewedAt,
    this.createdAt,
  });

  factory PaymentExtension.fromJson(Map<String, dynamic> json) {
    return PaymentExtension(
      id: (json['id'] ?? 0).toInt(),
      requestedDays: (json['requested_days'] ?? 0).toInt(),
      newEndDate: OwnerTenancy._parseDate(json['new_end_date']),
      reason: json['reason'] as String?,
      status: json['status'] ?? 'requested',
      requestedBy: json['requested_by'] != null ? (json['requested_by'] as num).toInt() : null,
      reviewedBy: json['reviewed_by'] != null ? (json['reviewed_by'] as num).toInt() : null,
      reviewedAt: json['reviewed_at'] != null ? DateTime.tryParse(json['reviewed_at'].toString()) : null,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
    );
  }
}