import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../config/theme.dart';
import '../../models/owner_wallet.dart';
import '../../providers/wallet_provider.dart';
import '../../services/wallet_service.dart';
import '../../utils/formatters.dart';
import '../../utils/withdrawal_status.dart';
import '../../widgets/badge_widget.dart';

/// Opens the withdrawal detail bottom sheet. Returns `true` if the withdrawal
/// was cancelled inside the sheet (so callers can refresh).
Future<bool> showWithdrawalDetailSheet(BuildContext context, OwnerWithdrawal withdrawal) async {
  final result = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    builder: (_) => Consumer(
      builder: (context, ref, _) {
        return WithdrawalDetailSheet(withdrawal: withdrawal);
      },
    ),
  );
  return result ?? false;
}

class WithdrawalDetailSheet extends ConsumerStatefulWidget {
  final OwnerWithdrawal withdrawal;

  const WithdrawalDetailSheet({super.key, required this.withdrawal});

  @override
  ConsumerState<WithdrawalDetailSheet> createState() => _WithdrawalDetailSheetState();
}

class _WithdrawalDetailSheetState extends ConsumerState<WithdrawalDetailSheet> {
  final WalletService _service = WalletService();
  WithdrawalDetail? _detail;
  String? _error;
  bool _loading = true;
  bool _cancelling = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final detail = await _service.getWithdrawalDetail(widget.withdrawal.id);
      if (!mounted) return;
      setState(() {
        _detail = detail;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.toString();
        _loading = false;
      });
    }
  }

  Future<void> _cancel() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Cancel Withdrawal'),
        content: const Text('The held amount will be released back to your available balance. Are you sure?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('No')),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Yes, Cancel', style: TextStyle(color: AppColors.error)),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    setState(() => _cancelling = true);
    try {
      await ref.read(walletProvider.notifier).cancelWithdrawal(widget.withdrawal.id);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Withdrawal request cancelled.'), backgroundColor: AppColors.secondary));
      Navigator.pop(context, true);
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppColors.error));
    } finally {
      if (mounted) setState(() => _cancelling = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final withdrawal = _detail?.withdrawal ?? widget.withdrawal;
    final ledger = _detail?.ledger ?? const <OwnerWalletLedgerEntry>[];
    return SafeArea(
      child: Container(
        padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
        decoration: const BoxDecoration(
          color: AppColors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
        ),
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Center(
                child: Container(
                  width: 40,
                  height: 4,
                  decoration: BoxDecoration(
                    color: AppColors.grey.withValues(alpha: 0.3),
                    borderRadius: BorderRadius.circular(4),
                  ),
                ),
              ),
              const SizedBox(height: 16),
              Row(
                children: [
                  Text(
                    formatWalletAmount(withdrawal.amount),
                    style: const TextStyle(fontSize: 28, fontWeight: FontWeight.bold),
                  ),
                  const Spacer(),
                  BadgeWidget(text: WithdrawalStatus.label(withdrawal.status),
                      color: WithdrawalStatus.color(withdrawal.status)),
                ],
              ),
              const SizedBox(height: 4),
              Text(
                '${withdrawal.methodLabel} · ${withdrawal.maskedDisplay}',
                style: const TextStyle(color: AppColors.grey, fontSize: 14),
              ),
              const SizedBox(height: 16),
              _detailRow('Requested', Formatters.dateTime(withdrawal.requestedAt?.toIso8601String())),
              if (withdrawal.processedAt != null)
                _detailRow('Processed', Formatters.dateTime(withdrawal.processedAt!.toIso8601String())),
              if (withdrawal.referenceId != null && withdrawal.referenceId!.isNotEmpty)
                _detailRow('Reference ID', withdrawal.referenceId!),
              const SizedBox(height: 8),
              if (withdrawal.adminRemark != null && withdrawal.adminRemark!.isNotEmpty)
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: AppColors.lightGrey,
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('Admin remark', style: TextStyle(fontSize: 12, color: AppColors.grey)),
                      const SizedBox(height: 4),
                      Text(withdrawal.adminRemark!, style: const TextStyle(fontSize: 14)),
                    ],
                  ),
                ),
              const SizedBox(height: 20),
              const Text('Timeline', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
              const SizedBox(height: 8),
              if (_loading)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 24),
                  child: Center(child: CircularProgressIndicator()),
                )
              else if (_error != null)
                Column(
                  children: [
                    Text(_error!, style: const TextStyle(color: AppColors.error, fontSize: 13)),
                    const SizedBox(height: 8),
                    TextButton(onPressed: _load, child: const Text('Retry')),
                  ],
                )
              else if (ledger.isEmpty)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 16),
                  child: Text('No ledger activity yet.',
                      style: TextStyle(color: AppColors.grey, fontSize: 13)),
                )
              else
                ...ledger.map((entry) => _TimelineRow(entry: entry)),
              const SizedBox(height: 16),
              if (withdrawal.isPending) ...[
                OutlinedButton.icon(
                  onPressed: _cancelling ? null : _cancel,
                  style: OutlinedButton.styleFrom(
                    foregroundColor: AppColors.error,
                    minimumSize: const Size.fromHeight(48),
                  ),
                  icon: _cancelling
                      ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2))
                      : const Icon(Icons.cancel_outlined),
                  label: const Text('Cancel Withdrawal'),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  Widget _detailRow(String label, String value) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: const TextStyle(color: AppColors.grey, fontSize: 14)),
          const SizedBox(width: 16),
          Flexible(
            child: Text(value,
                textAlign: TextAlign.right,
                style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
          ),
        ],
      ),
    );
  }
}

class _TimelineRow extends StatelessWidget {
  final OwnerWalletLedgerEntry entry;

  const _TimelineRow({required this.entry});

  @override
  Widget build(BuildContext context) {
    final label = _timelineLabel(entry);
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            padding: const EdgeInsets.all(6),
            decoration: BoxDecoration(
              color: entry.isInflow
                  ? AppColors.secondary.withValues(alpha: 0.1)
                  : AppColors.warning.withValues(alpha: 0.1),
              borderRadius: BorderRadius.circular(8),
            ),
            child: Icon(
              entry.isInflow ? Icons.south : Icons.north_west,
              size: 16,
              color: entry.isInflow ? AppColors.secondary : AppColors.warning,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(label, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
                const SizedBox(height: 2),
                Text(
                  Formatters.dateTime(entry.createdAt?.toIso8601String()),
                  style: const TextStyle(color: AppColors.grey, fontSize: 12),
                ),
              ],
            ),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Text(entry.signedAmount,
                  style: TextStyle(
                      fontWeight: FontWeight.w600,
                      fontSize: 14,
                      color: entry.isInflow ? AppColors.secondary : AppColors.warning)),
              Text('Bal ${formatWalletAmount(entry.balanceAfter)}',
                  style: const TextStyle(color: AppColors.grey, fontSize: 11)),
            ],
          ),
        ],
      ),
    );
  }

  static String _timelineLabel(OwnerWalletLedgerEntry e) {
    switch (e.kind) {
      case 'hold':
        return 'Funds held';
      case 'release':
        return 'Hold released';
      case 'debit':
        return 'Withdrawal completed';
      default:
        return e.typeLabel;
    }
  }
}