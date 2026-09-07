class WalletSummary {
  final double balance;
  final double totalEarned;
  final double totalWithdrawn;
  final double pendingAmount;

  const WalletSummary({
    required this.balance,
    required this.totalEarned,
    required this.totalWithdrawn,
    required this.pendingAmount,
  });

  factory WalletSummary.fromJson(Map<String, dynamic> json) {
    return WalletSummary(
      balance: (json['balance'] ?? 0).toDouble(),
      totalEarned: (json['total_earned'] ?? 0).toDouble(),
      totalWithdrawn: (json['total_withdrawn'] ?? 0).toDouble(),
      pendingAmount: (json['pending_amount'] ?? 0).toDouble(),
    );
  }

  factory WalletSummary.empty() {
    return const WalletSummary(
      balance: 0,
      totalEarned: 0,
      totalWithdrawn: 0,
      pendingAmount: 0,
    );
  }
}

class Withdrawal {
  final int id;
  final double amount;
  final String status;
  final String method;
  final String? upiId;
  final String? bankName;
  final String? accountHolder;
  final String? accountNumber;
  final String? ifscCode;
  final String? referenceId;
  final String? adminRemark;
  final DateTime? requestedAt;
  final DateTime? processedAt;

  Withdrawal({
    required this.id,
    required this.amount,
    required this.status,
    required this.method,
    this.upiId,
    this.bankName,
    this.accountHolder,
    this.accountNumber,
    this.ifscCode,
    this.referenceId,
    this.adminRemark,
    this.requestedAt,
    this.processedAt,
  });

  factory Withdrawal.fromJson(Map<String, dynamic> json) {
    return Withdrawal(
      id: json['id'] ?? 0,
      amount: (json['amount'] ?? 0).toDouble(),
      status: json['status'] ?? 'pending',
      method: json['method'] ?? 'bank',
      upiId: json['upi_id'],
      bankName: json['bank_name'],
      accountHolder: json['account_holder'],
      accountNumber: json['account_number'],
      ifscCode: json['ifsc_code'],
      referenceId: json['reference_id'],
      adminRemark: json['admin_remark'],
      requestedAt: json['requested_at'] != null
          ? DateTime.tryParse(json['requested_at'])
          : null,
      processedAt: json['processed_at'] != null
          ? DateTime.tryParse(json['processed_at'])
          : null,
    );
  }

  String get maskedDisplay {
    if (method == 'upi' && upiId != null) {
      return upiId!;
    }
    if (accountNumber != null && accountNumber!.length > 4) {
      final masked = '${'*' * (accountNumber!.length - 4)}${accountNumber!.substring(accountNumber!.length - 4)}';
      return '${bankName ?? ''} $masked';
    }
    return accountHolder ?? '';
  }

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
      case 'processed':
        return 'Processed';
      case 'rejected':
        return 'Rejected';
      default:
        return status;
    }
  }
}
