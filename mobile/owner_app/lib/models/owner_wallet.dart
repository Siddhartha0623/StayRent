import 'package:intl/intl.dart';

/// Formats a wallet money value consistently (₹ + 2 decimals, comma-grouped
/// like the backend's `number_format(..., 2)` error messages).
String formatWalletAmount(double amount) {
  return '₹${NumberFormat('#,##0.00', 'en_US').format(amount)}';
}

/// Summary of the owner wallet returned by `GET /owner-wallet/balance.php`.
///
/// `available_balance` always equals `balance` (funds on hold are already
/// deducted). `pending_hold` is reported separately for transparency.
class WalletBalance {
  final int ownerId;
  final double balance;
  final double availableBalance;
  final double totalEarned;
  final double totalWithdrawn;
  final double pendingHold;
  final double overdrawn;
  final double minWithdrawal;
  final double maxWithdrawal;
  final bool isVerified;
  final bool canWithdraw;

  const WalletBalance({
    required this.ownerId,
    required this.balance,
    required this.availableBalance,
    required this.totalEarned,
    required this.totalWithdrawn,
    required this.pendingHold,
    required this.overdrawn,
    required this.minWithdrawal,
    required this.maxWithdrawal,
    required this.isVerified,
    required this.canWithdraw,
  });

  factory WalletBalance.fromJson(Map<String, dynamic> json) {
    return WalletBalance(
      ownerId: _int(json['owner_id']),
      balance: _double(json['balance']),
      availableBalance: _double(json['available_balance']),
      totalEarned: _double(json['total_earned']),
      totalWithdrawn: _double(json['total_withdrawn']),
      pendingHold: _double(json['pending_hold']),
      overdrawn: _double(json['overdrawn']),
      minWithdrawal: _double(json['min_withdrawal']),
      maxWithdrawal: _double(json['max_withdrawal']),
      isVerified: json['is_verified'] == true,
      canWithdraw: json['can_withdraw'] == true,
    );
  }

  WalletBalance copyWith({
    int? ownerId,
    double? balance,
    double? availableBalance,
    double? totalEarned,
    double? totalWithdrawn,
    double? pendingHold,
    double? overdrawn,
    double? minWithdrawal,
    double? maxWithdrawal,
    bool? isVerified,
    bool? canWithdraw,
  }) {
    return WalletBalance(
      ownerId: ownerId ?? this.ownerId,
      balance: balance ?? this.balance,
      availableBalance: availableBalance ?? this.availableBalance,
      totalEarned: totalEarned ?? this.totalEarned,
      totalWithdrawn: totalWithdrawn ?? this.totalWithdrawn,
      pendingHold: pendingHold ?? this.pendingHold,
      overdrawn: overdrawn ?? this.overdrawn,
      minWithdrawal: minWithdrawal ?? this.minWithdrawal,
      maxWithdrawal: maxWithdrawal ?? this.maxWithdrawal,
      isVerified: isVerified ?? this.isVerified,
      canWithdraw: canWithdraw ?? this.canWithdraw,
    );
  }

  static double _double(dynamic v) =>
      v is num ? v.toDouble() : double.tryParse('$v') ?? 0.0;

  static int _int(dynamic v) =>
      v is num ? v.toInt() : int.tryParse('$v') ?? 0;
}

/// A single owner wallet ledger row (`GET /owner-wallet/ledger.php`).
///
/// `amount` is always positive; the direction is derived from `kind`
/// (+ for `credit`/`release`, − for `hold`/rent-reversal `debit`). A
/// `debit` with `source == 'withdrawal'` is a settlement marker — the funds
/// already left the balance at `hold` time, so it does not move `balance`.
class OwnerWalletLedgerEntry {
  final int id;
  final String kind; // credit | debit | hold | release
  final double amount;
  final double balanceAfter;
  final String source; // rent_installment | withdrawal | manual
  final int? sourceId;
  final int? tenancyId;
  final int? rentInstallmentId;
  final int? paymentOrderId;
  final int? withdrawalId;
  final String? gatewayPaymentId;
  final String? gatewayRefundId;
  final String? description;
  final Map<String, dynamic>? metadata;
  final DateTime? createdAt;

  const OwnerWalletLedgerEntry({
    required this.id,
    required this.kind,
    required this.amount,
    required this.balanceAfter,
    required this.source,
    this.sourceId,
    this.tenancyId,
    this.rentInstallmentId,
    this.paymentOrderId,
    this.withdrawalId,
    this.gatewayPaymentId,
    this.gatewayRefundId,
    this.description,
    this.metadata,
    this.createdAt,
  });

  factory OwnerWalletLedgerEntry.fromJson(Map<String, dynamic> json) {
    return OwnerWalletLedgerEntry(
      id: _int(json['id']),
      kind: json['kind'] ?? 'credit',
      amount: _double(json['amount']),
      balanceAfter: _double(json['balance_after']),
      source: json['source'] ?? 'manual',
      sourceId: _intOrNull(json['source_id']),
      tenancyId: _intOrNull(json['tenancy_id']),
      rentInstallmentId: _intOrNull(json['rent_installment_id']),
      paymentOrderId: _intOrNull(json['payment_order_id']),
      withdrawalId: _intOrNull(json['withdrawal_id']),
      gatewayPaymentId: json['gateway_payment_id'] as String?,
      gatewayRefundId: json['gateway_refund_id'] as String?,
      description: json['description'] as String?,
      metadata: json['metadata'] is Map<String, dynamic>
          ? Map<String, dynamic>.from(json['metadata'])
          : null,
      createdAt: _date(json['created_at']),
    );
  }

  bool get isInflow => kind == 'credit' || kind == 'release';

  bool get isWithdrawalSettlement => kind == 'debit' && source == 'withdrawal';

  double get balanceDelta =>
      isInflow ? amount : -amount;

  String get signedAmount {
    return '${isInflow ? '+' : '-'}${formatWalletAmount(amount)}';
  }

  String get typeLabel {
    switch (kind) {
      case 'credit':
        return 'Earnings';
      case 'hold':
        return 'Withdrawal held';
      case 'release':
        return 'Hold released';
      case 'debit':
        return isWithdrawalSettlement ? 'Withdrawal' : 'Earnings reversed';
      default:
        return kind;
    }
  }

  static double _double(dynamic v) =>
      v is num ? v.toDouble() : double.tryParse('$v') ?? 0.0;

  static int _int(dynamic v) =>
      v is num ? v.toInt() : int.tryParse('$v') ?? 0;

  static int? _intOrNull(dynamic v) =>
      v == null ? null : (v is num ? v.toInt() : int.tryParse('$v'));

  static DateTime? _date(dynamic v) {
    if (v == null || v.toString().isEmpty) return null;
    return DateTime.tryParse(v.toString());
  }
}

/// A withdrawal request as seen by the owner
/// (`GET /owner-wallet/withdrawals.php` item / `withdrawal-status` /
/// `POST /owner-wallet/withdraw.php` response).
class OwnerWithdrawal {
  final int id;
  final double amount;
  final String status; // pending | processing | completed | failed | cancelled
  final String method; // bank | upi
  final String? bankName;
  final String? accountHolder;
  final String maskedAccountNumber;
  final String maskedIfsc;
  final String maskedUpiId;
  final String? upiHolder;
  final String? referenceId;
  final String? adminRemark;
  final int? payoutAccountId;
  final DateTime? requestedAt;
  final DateTime? processedAt;

  const OwnerWithdrawal({
    required this.id,
    required this.amount,
    required this.status,
    required this.method,
    this.bankName,
    this.accountHolder,
    this.maskedAccountNumber = '',
    this.maskedIfsc = '',
    this.maskedUpiId = '',
    this.upiHolder,
    this.referenceId,
    this.adminRemark,
    this.payoutAccountId,
    this.requestedAt,
    this.processedAt,
  });

  factory OwnerWithdrawal.fromJson(Map<String, dynamic> json) {
    return OwnerWithdrawal(
      id: _int(json['id']),
      amount: _double(json['amount']),
      status: json['status'] ?? 'pending',
      method: json['method'] ?? 'bank',
      bankName: json['bank_name'] as String?,
      accountHolder: json['account_holder'] as String?,
      maskedAccountNumber: json['masked_account_number'] ?? '',
      maskedIfsc: json['masked_ifsc'] ?? '',
      maskedUpiId: json['masked_upi_id'] ?? '',
      upiHolder: json['upi_holder'] as String?,
      referenceId: json['reference_id'] as String?,
      adminRemark: json['admin_remark'] as String?,
      payoutAccountId: json['payout_account_id'] != null
          ? (json['payout_account_id'] is num
              ? (json['payout_account_id'] as num).toInt()
              : int.tryParse('${json['payout_account_id']}'))
          : null,
      requestedAt: _date(json['requested_at']),
      processedAt: _date(json['processed_at']),
    );
  }

  bool get isPending => status == 'pending';

  String get statusLabel {
    switch (status) {
      case 'pending':
        return 'Pending';
      case 'processing':
        return 'Processing';
      case 'completed':
        return 'Completed';
      case 'failed':
        return 'Failed';
      case 'cancelled':
        return 'Cancelled';
      default:
        return status;
    }
  }

  String get methodLabel => method == 'upi' ? 'UPI' : 'Bank';

  /// Masked payout details for display, e.g. `HDFC Bank ••••••••••3322` or
  /// `r***@okhdfcbank`.
  String get maskedDisplay {
    if (method == 'upi') {
      final upi = maskedUpiId;
      if (upi.isNotEmpty) return upi;
      return upiHolder ?? 'UPI';
    }
    final masked = maskedAccountNumber;
    if (masked.isNotEmpty) return masked;
    return bankName ?? accountHolder ?? 'Bank';
  }

  String get maskedIfscDisplay => maskedIfsc.isNotEmpty ? maskedIfsc : '';

  static double _double(dynamic v) =>
      v is num ? v.toDouble() : double.tryParse('$v') ?? 0.0;

  static int _int(dynamic v) =>
      v is num ? v.toInt() : int.tryParse('$v') ?? 0;

  static DateTime? _date(dynamic v) {
    if (v == null || v.toString().isEmpty) return null;
    return DateTime.tryParse(v.toString());
  }
}

/// A saved payout instrument (bank or UPI).
class OwnerPayoutAccount {
  final int id;
  final String method; // bank | upi
  final String? label;
  final String? bankName;
  final String? accountHolder;
  final String maskedAccountNumber;
  final String maskedIfsc;
  final String maskedUpiId;
  final String? upiHolder;
  final bool isDefault;
  final bool isVerified;
  final String? verifiedAt;
  final bool isActive;
  final String? createdAt;

  const OwnerPayoutAccount({
    required this.id,
    required this.method,
    this.label,
    this.bankName,
    this.accountHolder,
    this.maskedAccountNumber = '',
    this.maskedIfsc = '',
    this.maskedUpiId = '',
    this.upiHolder,
    required this.isDefault,
    required this.isVerified,
    this.verifiedAt,
    required this.isActive,
    this.createdAt,
  });

  factory OwnerPayoutAccount.fromJson(Map<String, dynamic> json) {
    return OwnerPayoutAccount(
      id: _int(json['id']),
      method: json['method'] ?? 'bank',
      label: json['label'] as String?,
      bankName: json['bank_name'] as String?,
      accountHolder: json['account_holder'] as String?,
      maskedAccountNumber: json['masked_account_number'] ?? '',
      maskedIfsc: json['masked_ifsc'] ?? '',
      maskedUpiId: json['masked_upi_id'] ?? '',
      upiHolder: json['upi_holder'] as String?,
      isDefault: json['is_default'] == true,
      isVerified: json['is_verified'] == true,
      verifiedAt: json['verified_at'] as String?,
      isActive: json['is_active'] != false,
      createdAt: json['created_at'] as String?,
    );
  }

  bool get isUpI => method == 'upi';

  bool get isBank => method == 'bank';

  String get methodLabel => isUpI ? 'UPI' : 'Bank';

  String get displayName {
    if (label != null && label!.isNotEmpty) return label!;
    if (isUpI) return upiHolder ?? 'UPI account';
    return bankName ?? accountHolder ?? 'Bank account';
  }

  String get holderName => isUpI ? (upiHolder ?? '') : (accountHolder ?? '');

  /// Masked instrument details (no raw account/UPI/IFSC ever shown).
  String get maskedDetails {
    if (isUpI) {
      final upi = maskedUpiId;
      return upi.isNotEmpty ? upi : holderName;
    }
    final parts = <String>[
      if (maskedAccountNumber.isNotEmpty) maskedAccountNumber,
      if (maskedIfsc.isNotEmpty) 'IFSC $maskedIfsc',
    ];
    return parts.join('\n');
  }

  String get verificationLabel => isVerified ? 'Verified' : 'Awaiting review';

  static int _int(dynamic v) =>
      v is num ? v.toInt() : int.tryParse('$v') ?? 0;
}

/// The withdrawal detail endpoint combines the withdrawal with its tiny
/// ledger timeline and the current wallet balance.
class WithdrawalDetail {
  final OwnerWithdrawal withdrawal;
  final List<OwnerWalletLedgerEntry> ledger;
  final double balance;

  const WithdrawalDetail({
    required this.withdrawal,
    required this.ledger,
    required this.balance,
  });

  factory WithdrawalDetail.fromJson(Map<String, dynamic> json) {
    final withdrawal = json['withdrawal'] is Map<String, dynamic>
        ? OwnerWithdrawal.fromJson(json['withdrawal'])
        : OwnerWithdrawal.fromJson(const {});
    final rawLedger = json['ledger'];
    final ledger = rawLedger is List
        ? rawLedger
            .map((e) => OwnerWalletLedgerEntry.fromJson(
                Map<String, dynamic>.from(e as Map)))
            .toList()
        : <OwnerWalletLedgerEntry>[];
    return WithdrawalDetail(
      withdrawal: withdrawal,
      ledger: ledger,
      balance: _double(json['balance']),
    );
  }

  static double _double(dynamic v) =>
      v is num ? v.toDouble() : double.tryParse('$v') ?? 0.0;
}