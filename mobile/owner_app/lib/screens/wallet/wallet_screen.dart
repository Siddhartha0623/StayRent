import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../config/theme.dart';
import '../../models/owner_wallet.dart';
import '../../providers/wallet_provider.dart';
import '../../utils/formatters.dart';
import '../../utils/withdrawal_status.dart';
import '../../widgets/badge_widget.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/loading_shimmer.dart';
import 'withdrawal_detail_sheet.dart';

class WalletScreen extends ConsumerStatefulWidget {
  const WalletScreen({super.key});

  @override
  ConsumerState<WalletScreen> createState() => _WalletScreenState();
}

class _WalletScreenState extends ConsumerState<WalletScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) ref.read(walletProvider.notifier).refreshAll();
    });
  }

  Future<void> _openWithdraw() async {
    final changed = await context.push<bool>('/wallet/withdraw');
    if (changed == true && mounted) {
      await ref.read(walletProvider.notifier).refreshAll();
    }
  }

  Future<void> _openPayoutAccounts() async {
    await context.push<void>('/wallet/payout-accounts');
  }

  Future<void> _onRefresh() {
    return ref.read(walletProvider.notifier).refreshAll();
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(walletProvider);
    final balance = state.balance;

    return Scaffold(
      appBar: AppBar(title: const Text('Wallet')),
      body: state.isLoading && balance == null
          ? ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              children: const [LoadingShimmer()],
            )
          : RefreshIndicator(
              onRefresh: _onRefresh,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.all(16),
                children: [
                  _BalanceCard(balance: balance),
                  const SizedBox(height: 16),
                  Row(
                    children: [
                      Expanded(
                        child: CustomButton(
                          text: 'Withdraw Money',
                          onPressed: _openWithdraw,
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: CustomButton(
                          text: 'Payout Accounts',
                          isOutlined: true,
                          onPressed: _openPayoutAccounts,
                        ),
                      ),
                    ],
                  ),
                  if (state.error != null) ...[
                    const SizedBox(height: 12),
                    _WalletErrorBanner(
                      error: state.error!,
                      onRetry: _onRefresh,
                    ),
                  ],
                  const SizedBox(height: 24),
                  const _SectionHeader('Transactions'),
                  const SizedBox(height: 12),
                  if (state.ledger.isEmpty)
                    const _SubEmptyState(
                      icon: Icons.receipt_long_outlined,
                      text: 'No transactions yet',
                      subtitle: 'Rent earnings and withdrawal activity will appear here',
                    )
                  else ...[
                    ...state.ledger.map(_ledgerTile),
                    if (state.hasMoreLedger)
                      _LoadMore(
                        loading: state.ledgerLoadingMore,
                        onLoadMore: () =>
                            ref.read(walletProvider.notifier).loadMoreLedger(),
                      ),
                  ],
                  const SizedBox(height: 24),
                  const _SectionHeader('Withdrawals'),
                  const SizedBox(height: 12),
                  if (state.withdrawals.isEmpty)
                    const _SubEmptyState(
                      icon: Icons.currency_rupee_outlined,
                      text: 'No withdrawals yet',
                      subtitle: 'Withdraw your available balance to any of your payout accounts',
                    )
                  else ...[
                    ...state.withdrawals.map(_withdrawalTile),
                    if (state.hasMoreWithdrawals)
                      _LoadMore(
                        loading: state.withdrawalsLoadingMore,
                        onLoadMore: () =>
                            ref.read(walletProvider.notifier).loadMoreWithdrawals(),
                      ),
                  ],
                  const SizedBox(height: 24),
                ],
              ),
            ),
    );
  }

  Widget _ledgerTile(OwnerWalletLedgerEntry entry) {
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Container(
              padding: const EdgeInsets.all(8),
              decoration: BoxDecoration(
                color: WithdrawalStatus.ledgerColor(entry).withValues(alpha: 0.1),
                borderRadius: BorderRadius.circular(8),
              ),
              child: Icon(
                WithdrawalStatus.ledgerIcon(entry),
                size: 18,
                color: WithdrawalStatus.ledgerColor(entry),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(entry.typeLabel,
                      style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
                  if (entry.description != null && entry.description!.isNotEmpty) ...[
                    const SizedBox(height: 2),
                    Text(entry.description!,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(color: AppColors.grey, fontSize: 12)),
                  ],
                  const SizedBox(height: 4),
                  Text(Formatters.dateTime(entry.createdAt?.toIso8601String()),
                      style: const TextStyle(color: AppColors.grey, fontSize: 12)),
                ],
              ),
            ),
            const SizedBox(width: 8),
            Column(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Text(entry.signedAmount,
                    style: TextStyle(
                        fontWeight: FontWeight.w700,
                        fontSize: 14,
                        color: WithdrawalStatus.ledgerColor(entry))),
                const SizedBox(height: 4),
                Text('Bal ${formatWalletAmount(entry.balanceAfter)}',
                    style: const TextStyle(color: AppColors.grey, fontSize: 11)),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _withdrawalTile(OwnerWithdrawal wd) {
    final statusColor = WithdrawalStatus.color(wd.status);
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: () async {
          final cancelled = await showWithdrawalDetailSheet(context, wd);
          if (cancelled && mounted) {
            await ref.read(walletProvider.notifier).refreshAll();
          }
        },
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Row(
            children: [
              Container(
                padding: const EdgeInsets.all(8),
                decoration: BoxDecoration(
                  color: statusColor.withValues(alpha: 0.1),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Icon(
                  WithdrawalStatus.icon(wd.status),
                  size: 18,
                  color: statusColor,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(wd.statusLabel,
                        style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
                    const SizedBox(height: 2),
                    Text(
                      '${wd.methodLabel} · ${wd.maskedDisplay}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(color: AppColors.grey, fontSize: 13),
                    ),
                    const SizedBox(height: 2),
                    Text(Formatters.dateTime(wd.requestedAt?.toIso8601String()),
                        style: const TextStyle(color: AppColors.grey, fontSize: 12)),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Text(formatWalletAmount(wd.amount),
                      style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                  const SizedBox(height: 4),
                  BadgeWidget(text: wd.statusLabel, color: statusColor),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _BalanceCard extends StatelessWidget {
  final WalletBalance? balance;

  const _BalanceCard({required this.balance});

  @override
  Widget build(BuildContext context) {
    final b = balance;
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          colors: [AppColors.primary, AppColors.primaryDark],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Available Balance',
              style: TextStyle(color: Colors.white70, fontSize: 13)),
          const SizedBox(height: 4),
          Text(
            formatWalletAmount(b?.availableBalance ?? 0),
            style: const TextStyle(
                color: Colors.white, fontSize: 32, fontWeight: FontWeight.bold),
          ),
          if ((b?.overdrawn ?? 0) > 0) ...[
            const SizedBox(height: 4),
            Text('Overdrawn ${formatWalletAmount(b!.overdrawn)}',
                style: TextStyle(color: Colors.white.withValues(alpha: 0.9), fontSize: 12)),
          ],
          if (b != null && !b.isVerified) ...[
            const SizedBox(height: 8),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
              decoration: BoxDecoration(
                color: Colors.white.withValues(alpha: 0.2),
                borderRadius: BorderRadius.circular(12),
              ),
              child: const Text('Complete verification to withdraw',
                  style: TextStyle(color: Colors.white, fontSize: 12)),
            ),
          ],
          const SizedBox(height: 20),
          Row(
            children: [
              _balanceStat('Earned', b?.totalEarned ?? 0, Icons.trending_up),
              _divider(),
              _balanceStat('On Hold', b?.pendingHold ?? 0, Icons.lock),
              _divider(),
              _balanceStat('Withdrawn', b?.totalWithdrawn ?? 0, Icons.arrow_upward),
            ],
          ),
        ],
      ),
    );
  }

  Widget _divider() => Container(width: 1, height: 32, color: Colors.white24);

  Widget _balanceStat(String label, double value, IconData icon) {
    return Expanded(
      child: Column(
        children: [
          Icon(icon, color: Colors.white70, size: 16),
          const SizedBox(height: 4),
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(formatWalletAmount(value),
                style: const TextStyle(
                    color: Colors.white, fontSize: 14, fontWeight: FontWeight.w700)),
          ),
          const SizedBox(height: 2),
          Text(label, style: const TextStyle(color: Colors.white70, fontSize: 11)),
        ],
      ),
    );
  }
}

class _SectionHeader extends StatelessWidget {
  final String text;

  const _SectionHeader(this.text);

  @override
  Widget build(BuildContext context) {
    return Text(text,
        style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold));
  }
}

class _SubEmptyState extends StatelessWidget {
  final IconData icon;
  final String text;
  final String subtitle;

  const _SubEmptyState({
    required this.icon,
    required this.text,
    required this.subtitle,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(24),
      decoration: BoxDecoration(
        color: AppColors.lightGrey,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        children: [
          Icon(icon, size: 40, color: AppColors.grey.withValues(alpha: 0.4)),
          const SizedBox(height: 12),
          Text(text,
              style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600, color: AppColors.dark)),
          const SizedBox(height: 4),
          Text(subtitle,
              textAlign: TextAlign.center,
              style: const TextStyle(color: AppColors.grey, fontSize: 13)),
        ],
      ),
    );
  }
}

class _LoadMore extends StatelessWidget {
  final bool loading;
  final VoidCallback onLoadMore;

  const _LoadMore({required this.loading, required this.onLoadMore});

  @override
  Widget build(BuildContext context) {
    return Center(
      child: loading
          ? const Padding(
              padding: EdgeInsets.all(12),
              child: SizedBox(
                width: 22,
                height: 22,
                child: CircularProgressIndicator(strokeWidth: 2),
              ),
            )
          : TextButton(onPressed: onLoadMore, child: const Text('Load more')),
    );
  }
}

class _WalletErrorBanner extends StatelessWidget {
  final String error;
  final Future<void> Function() onRetry;

  const _WalletErrorBanner({required this.error, required this.onRetry});

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: AppColors.error.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.error.withValues(alpha: 0.3)),
      ),
      child: Row(
        children: [
          const Icon(Icons.cloud_off_outlined, size: 18, color: AppColors.error),
          const SizedBox(width: 8),
          Expanded(
            child: Text(error,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(color: AppColors.error, fontSize: 13)),
          ),
          TextButton(
            onPressed: () async {
              await onRetry();
            },
            style: TextButton.styleFrom(foregroundColor: AppColors.error),
            child: const Text('Retry'),
          ),
        ],
      ),
    );
  }
}