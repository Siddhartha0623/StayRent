import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:google_fonts/google_fonts.dart';
import '../../config/theme.dart';
import '../../models/wallet.dart';
import '../../providers/wallet_provider.dart';
import '../../utils/formatters.dart';
import '../../widgets/loading_shimmer.dart';
import '../../widgets/empty_state.dart';

class WithdrawalHistoryScreen extends ConsumerStatefulWidget {
  const WithdrawalHistoryScreen({super.key});

  @override
  ConsumerState<WithdrawalHistoryScreen> createState() =>
      _WithdrawalHistoryScreenState();
}

class _WithdrawalHistoryScreenState
    extends ConsumerState<WithdrawalHistoryScreen> {
  final ScrollController _scrollController = ScrollController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback(
      (_) => ref.read(walletProvider.notifier).fetchHistory(refresh: true),
    );
    _scrollController.addListener(_onScroll);
  }

  void _onScroll() {
    if (_scrollController.position.pixels >=
        _scrollController.position.maxScrollExtent - 200) {
      final state = ref.read(walletProvider);
      if (state.hasMore && state.status != WalletStatus.loading) {
        ref.read(walletProvider.notifier).fetchHistory();
      }
    }
  }

  @override
  void dispose() {
    _scrollController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final walletState = ref.watch(walletProvider);

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        title: Text(
          'Withdrawal History',
          style: GoogleFonts.poppins(
            fontSize: 20,
            fontWeight: FontWeight.w600,
          ),
        ),
      ),
      body: walletState.history.isEmpty &&
              walletState.status == WalletStatus.loading
          ? const LoadingShimmer(height: 80, count: 8)
          : walletState.history.isEmpty
              ? const EmptyState(
                  icon: Icons.receipt_long_outlined,
                  title: 'No withdrawals yet',
                  subtitle: 'Your withdrawal requests will appear here',
                )
              : RefreshIndicator(
                  onRefresh: () => ref
                      .read(walletProvider.notifier)
                      .fetchHistory(refresh: true),
                  child: ListView.builder(
                    controller: _scrollController,
                    padding: const EdgeInsets.all(16),
                    itemCount: walletState.history.length +
                        (walletState.hasMore ? 1 : 0),
                    itemBuilder: (context, index) {
                      if (index == walletState.history.length) {
                        return const Padding(
                          padding: EdgeInsets.all(16),
                          child: Center(child: CircularProgressIndicator()),
                        );
                      }
                      final wd = walletState.history[index];
                      return _buildWithdrawalItem(wd);
                    },
                  ),
                ),
    );
  }

  Widget _buildWithdrawalItem(Withdrawal wd) {
    final statusColor = _statusColor(wd.status);
    final iconData =
        wd.method == 'upi' ? Icons.phone_android : Icons.account_balance;
    final isNegative = ['completed', 'processed'].contains(wd.status);

    return GestureDetector(
      onTap: () => context.push('/withdrawal-detail/${wd.id}'),
      child: Container(
        margin: const EdgeInsets.only(bottom: 10),
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: AppColors.surface,
          borderRadius: BorderRadius.circular(12),
          boxShadow: [
            BoxShadow(
              color: Colors.black.withValues(alpha: 0.04),
              blurRadius: 8,
              offset: const Offset(0, 2),
            ),
          ],
        ),
        child: Row(
          children: [
            Container(
              width: 44,
              height: 44,
              decoration: BoxDecoration(
                color: statusColor.withValues(alpha: 0.1),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Icon(iconData, color: statusColor, size: 22),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          wd.maskedDisplay,
                          style: GoogleFonts.poppins(
                            fontSize: 13,
                            fontWeight: FontWeight.w600,
                            color: AppColors.textPrimary,
                          ),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                      Text(
                        '${isNegative ? '-' : ''}${formatCurrency(wd.amount)}',
                        style: GoogleFonts.poppins(
                          fontSize: 15,
                          fontWeight: FontWeight.bold,
                          color: statusColor,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 4),
                  Row(
                    children: [
                      Container(
                        padding: const EdgeInsets.symmetric(
                            horizontal: 8, vertical: 2),
                        decoration: BoxDecoration(
                          color: statusColor.withValues(alpha: 0.1),
                          borderRadius: BorderRadius.circular(6),
                        ),
                        child: Text(
                          wd.statusLabel,
                          style: GoogleFonts.poppins(
                            fontSize: 11,
                            fontWeight: FontWeight.w600,
                            color: statusColor,
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Text(
                        wd.method.toUpperCase(),
                        style: GoogleFonts.poppins(
                          fontSize: 11,
                          color: AppColors.textHint,
                        ),
                      ),
                      const Spacer(),
                      if (wd.requestedAt != null)
                        Text(
                          formatTimeAgo(wd.requestedAt!),
                          style: GoogleFonts.poppins(
                            fontSize: 11,
                            color: AppColors.textHint,
                          ),
                        ),
                    ],
                  ),
                  if (wd.adminRemark != null && wd.adminRemark!.isNotEmpty) ...[
                    const SizedBox(height: 4),
                    Text(
                      wd.adminRemark!,
                      style: GoogleFonts.poppins(
                        fontSize: 11,
                        color: AppColors.textSecondary,
                        fontStyle: FontStyle.italic,
                      ),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ],
                  if (wd.referenceId != null && wd.referenceId!.isNotEmpty) ...[
                    const SizedBox(height: 2),
                    Text(
                      'Ref: ${wd.referenceId}',
                      style: GoogleFonts.poppins(
                        fontSize: 11,
                        color: AppColors.info,
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Color _statusColor(String status) {
    switch (status) {
      case 'pending':
        return AppColors.pending;
      case 'processing':
        return AppColors.info;
      case 'completed':
      case 'processed':
        return AppColors.success;
      case 'failed':
        return AppColors.error;
      case 'cancelled':
      case 'rejected':
        return AppColors.cancelled;
      default:
        return AppColors.textSecondary;
    }
  }
}
