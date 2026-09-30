import 'package:flutter/material.dart';
import '../config/theme.dart';
import '../models/owner_wallet.dart';

/// Shared label/colour/icon mapping for withdrawal statuses and ledger kinds
/// so every wallet screen renders them identically.
class WithdrawalStatus {
  WithdrawalStatus._();

  static String label(String status) {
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

  static Color color(String status) {
    switch (status) {
      case 'pending':
        return AppColors.warning;
      case 'processing':
        return AppColors.primary;
      case 'completed':
        return AppColors.success;
      case 'failed':
        return AppColors.error;
      case 'cancelled':
        return AppColors.grey;
      default:
        return AppColors.grey;
    }
  }

  static IconData icon(String status) {
    switch (status) {
      case 'pending':
        return Icons.hourglass_top;
      case 'processing':
        return Icons.sync;
      case 'completed':
        return Icons.check_circle;
      case 'failed':
        return Icons.cancel;
      case 'cancelled':
        return Icons.block;
      default:
        return Icons.compare_arrows;
    }
  }

  static IconData ledgerIcon(OwnerWalletLedgerEntry entry) {
    if (entry.kind == 'hold') return Icons.lock;
    if (entry.kind == 'release') return Icons.lock_open;
    if (entry.isWithdrawalSettlement) return Icons.arrow_upward;
    if (entry.kind == 'credit') return Icons.south;
    return Icons.north;
  }

  static Color ledgerColor(OwnerWalletLedgerEntry entry) {
    if (entry.isInflow) return AppColors.success;
    if (entry.kind == 'hold' || entry.kind == 'release') return AppColors.warning;
    return AppColors.error;
  }
}