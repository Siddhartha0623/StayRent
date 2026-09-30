import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../config/theme.dart';
import '../../models/owner_wallet.dart';
import '../../providers/wallet_provider.dart';
import '../../services/api_service.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/custom_text_field.dart';
import '../../widgets/loading_shimmer.dart';

class WithdrawScreen extends ConsumerStatefulWidget {
  const WithdrawScreen({super.key});

  @override
  ConsumerState<WithdrawScreen> createState() => _WithdrawScreenState();
}

class _WithdrawScreenState extends ConsumerState<WithdrawScreen> {
  final _formKey = GlobalKey<FormState>();
  final _amountController = TextEditingController();
  int? _selectedAccountId;
  bool _showConfirm = false;
  bool _confirmInFlight = false;
  WalletState _walletState = const WalletState();

  @override
  void initState() {
    super.initState();
    final notifier = ref.read(walletProvider.notifier);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        notifier.fetchBalance();
        notifier.fetchAccounts();
      }
    });
  }

  @override
  void dispose() {
    _amountController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    _walletState = ref.watch(walletProvider);
    final balance = _walletState.balance;

    return Scaffold(
      appBar: AppBar(title: const Text('Withdraw Money')),
      body: _walletState.isLoading && balance == null
          ? ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              children: const [LoadingShimmer()],
            )
          : ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.all(16),
              children: [
                if (balance == null && _walletState.error != null)
                  _ErrorCard(
                    message: _walletState.error!,
                    onRetry: () {
                      ref.read(walletProvider.notifier).fetchBalance();
                      ref.read(walletProvider.notifier).fetchAccounts();
                    },
                  )
                else if (balance != null && !balance.isVerified)
                  _UnverifiedGate(
                    onGoVerify: () => context.push('/verification'),
                    onRetry: () => ref.read(walletProvider.notifier).fetchBalance(),
                  )
                else if (balance != null) ...[
                  _AvailableCard(
                    available: balance.availableBalance,
                    min: balance.minWithdrawal,
                    max: balance.maxWithdrawal,
                  ),
                  const SizedBox(height: 20),
                  _accountSection(),
                  const SizedBox(height: 20),
                  if (!_showConfirm) _amountStep(balance) else _confirmStep(balance),
                ],
              ],
            ),
    );
  }

  // ---------------------------------------------------------------------------
  // Step 1: choose account + amount
  // ---------------------------------------------------------------------------

  Widget _amountStep(WalletBalance balance) {
    final verifiedAccounts = _verifiedAccounts;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text('Amount', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
        const SizedBox(height: 8),
        Form(
          key: _formKey,
          child: CustomTextField(
            controller: _amountController,
            label: 'Amount (₹)',
            prefixIcon: Icons.currency_rupee,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            inputFormatters: [
              FilteringTextInputFormatter.allow(RegExp(r'^\d*\.?\d{0,2}')),
            ],
            validator: (value) => _validateAmount(value, balance, verifiedAccounts),
          ),
        ),
        const SizedBox(height: 8),
        Text(
          'Minimum ${formatWalletAmount(balance.minWithdrawal)} · Maximum ${formatWalletAmount(balance.maxWithdrawal)} per request',
          style: const TextStyle(color: AppColors.grey, fontSize: 12),
        ),
        const SizedBox(height: 20),
        CustomButton(
          text: 'Continue',
          onPressed: () {
            if (_selectedAccountId == null) {
              _toast('Select a verified payout account first');
              return;
            }
            if (!(_formKey.currentState?.validate() ?? false)) return;
            setState(() => _showConfirm = true);
          },
        ),
      ],
    );
  }

  // ---------------------------------------------------------------------------
  // Step 2: confirmation
  // ---------------------------------------------------------------------------

  Widget _confirmStep(WalletBalance balance) {
    final amount = double.tryParse(_amountController.text.trim()) ?? 0;
    final account = _verifiedAccounts
        .where((a) => a.id == _selectedAccountId)
        .firstOrNull;
    final balanceAfter = balance.availableBalance - amount;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text('Confirmation', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
        const SizedBox(height: 12),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                _confirmRow('Amount', formatWalletAmount(amount)),
                if (account != null) ...[
                  _confirmRow('Payout method', account.methodLabel),
                  _confirmRow('Account', account.maskedDetails.replaceAll('\n', ' · ')),
                  if (account.holderName.isNotEmpty)
                    _confirmRow('Account holder', account.holderName),
                ],
                _confirmRow('Available after', formatWalletAmount(balanceAfter),
                    emphasis: balanceAfter >= 0),
                if (account != null && account.isDefault)
                  const Padding(
                    padding: EdgeInsets.only(top: 4),
                    child: Text('Default payout account selected',
                        style: TextStyle(color: AppColors.primary, fontSize: 12)),
                  ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 16),
        Row(
          children: [
            Expanded(
              child: CustomButton(
                text: 'Edit',
                isOutlined: true,
                onPressed: () => setState(() => _showConfirm = false),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: CustomButton(
                text: 'Confirm Withdrawal',
                isLoading: _confirmInFlight,
                onPressed: _confirmInFlight ? null : _submit,
              ),
            ),
          ],
        ),
      ],
    );
  }

  Widget _confirmRow(String label, String value, {bool emphasis = false}) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: const TextStyle(color: AppColors.grey, fontSize: 14)),
          Text(value,
              style: TextStyle(
                  fontWeight: emphasis ? FontWeight.w700 : FontWeight.w600,
                  fontSize: 14,
                  color: emphasis ? AppColors.secondary : AppColors.dark)),
        ],
      ),
    );
  }

  Future<void> _submit() async {
    if (_confirmInFlight) return;
    final amount = double.tryParse(_amountController.text.trim()) ?? 0;
    if (amount <= 0) return;
    setState(() => _confirmInFlight = true);
    try {
      await ref.read(walletProvider.notifier).requestWithdrawal(
            amount: amount,
            payoutAccountId: _selectedAccountId,
          );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Withdrawal request submitted for review.'),
          backgroundColor: AppColors.secondary),
      );
      context.pop(true);
    } on ApiException catch (e) {
      if (!mounted) return;
      _handleSubmitError(e);
    } catch (e) {
      if (!mounted) return;
      _toast(e.toString());
    } finally {
      if (mounted) setState(() => _confirmInFlight = false);
    }
  }

  void _handleSubmitError(ApiException e) {
    switch (e.statusCode) {
      case 401:
        _toast('Session expired. Please login again.');
        break;
      case 403:
        _toast(e.message);
        ref.read(walletProvider.notifier).fetchBalance();
        break;
      case 422:
        final errors = e.errors;
        if (errors != null && errors.containsKey('available_balance')) {
          final available = errors['available_balance'];
          final msg = available is num
              ? 'Insufficient available balance. Available: ${formatWalletAmount(available.toDouble())}'
              : e.message;
          _toast(msg);
          ref.read(walletProvider.notifier).fetchBalance();
        } else if (errors != null && errors.isNotEmpty) {
          final messages = errors.values.whereType<String>();
          _toast(messages.isNotEmpty ? messages.join('\n') : e.message);
        } else {
          _toast('Withdrawal failed: ${e.message}');
        }
        break;
      default:
        _toast(e.message);
    }
  }

  String? _validateAmount(String? value, WalletBalance balance,
      List<OwnerPayoutAccount> verifiedAccounts) {
    if (verifiedAccounts.isEmpty) return 'Add and get a payout account verified first';
    if (value == null || value.trim().isEmpty) return 'Enter an amount';
    final amount = double.tryParse(value.trim());
    if (amount == null || amount <= 0) return 'Enter a valid amount';
    if (amount < balance.minWithdrawal) {
      return 'Minimum withdrawal is ${formatWalletAmount(balance.minWithdrawal)}';
    }
    if (amount > balance.maxWithdrawal) {
      return 'Maximum withdrawal is ${formatWalletAmount(balance.maxWithdrawal)}';
    }
    if (amount > balance.availableBalance) {
      return 'Insufficient available balance';
    }
    return null;
  }

  // ---------------------------------------------------------------------------
  // Account selection
  // ---------------------------------------------------------------------------

  List<OwnerPayoutAccount> get _accounts => _walletState.accounts
      .where((a) => a.isActive)
      .toList();

  List<OwnerPayoutAccount> get _verifiedAccounts =>
      _walletState.accounts.where((a) => a.isActive && a.isVerified).toList();

  Widget _accountSection() {
    if (_walletState.accountsLoading) {
      return const Center(
        child: Padding(
          padding: EdgeInsets.all(16),
          child: CircularProgressIndicator(),
        ),
      );
    }
    if (_accounts.isEmpty) {
      return _NoVerifiedAccount(
        onAdd: () => context.push('/wallet/payout-accounts'),
      );
    }
    final verified = _verifiedAccounts;
    final verifiedIds = verified.map((a) => a.id).toSet();
    if (_selectedAccountId != null && !verifiedIds.contains(_selectedAccountId)) {
      final defaultAccount = verified.where((a) => a.isDefault).firstOrNull;
      _selectedAccountId = defaultAccount?.id ?? verified.firstOrNull?.id;
    }
    if (_selectedAccountId == null && verified.isNotEmpty) {
      final defaultAccount = verified.where((a) => a.isDefault).firstOrNull;
      _selectedAccountId = defaultAccount?.id ?? verified.first.id;
    }
    final unverified = _accounts.where((a) => !a.isVerified).toList();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text('Payout account',
            style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
        const SizedBox(height: 8),
        if (verified.isEmpty)
          _NoVerifiedAccount(onAdd: () => context.push('/wallet/payout-accounts'))
        else
          ...verified.map((a) => _AccountTile(
                account: a,
                selected: a.id == _selectedAccountId,
                onTap: () => setState(() => _selectedAccountId = a.id),
              )),
        if (unverified.isNotEmpty) ...[
          const SizedBox(height: 12),
          const Text('Awaiting admin verification',
              style: TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
          const SizedBox(height: 4),
          ...unverified.map((a) => _AccountTile(
                account: a,
                selected: false,
                onTap: null,
              )),
        ],
      ],
    );
  }

  void _toast(String message) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(message), backgroundColor: AppColors.error),
    );
  }
}

class _AvailableCard extends StatelessWidget {
  final double available;
  final double min;
  final double max;

  const _AvailableCard({
    required this.available,
    required this.min,
    required this.max,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          colors: [AppColors.secondary, AppColors.secondaryDark],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Available Balance',
              style: TextStyle(color: Colors.white70, fontSize: 13)),
          const SizedBox(height: 4),
          Text(formatWalletAmount(available),
              style: const TextStyle(
                  color: Colors.white, fontSize: 28, fontWeight: FontWeight.bold)),
          const SizedBox(height: 8),
          Text(
            'Min ${formatWalletAmount(min)} · Max ${formatWalletAmount(max)}',
            style: const TextStyle(color: Colors.white70, fontSize: 12),
          ),
        ],
      ),
    );
  }
}

class _AccountTile extends StatelessWidget {
  final OwnerPayoutAccount account;
  final bool selected;
  final VoidCallback? onTap;

  const _AccountTile({
    required this.account,
    required this.selected,
    this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    final selectable = onTap != null;
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(12),
        side: BorderSide(
          color: selected
              ? AppColors.primary
              : Colors.transparent,
          width: 2,
        ),
      ),
      child: ListTile(
        onTap: onTap,
        enabled: selectable,
        leading: Container(
          padding: const EdgeInsets.all(8),
          decoration: BoxDecoration(
            color: AppColors.primary.withValues(alpha: 0.1),
            borderRadius: BorderRadius.circular(8),
          ),
          child: Icon(
            account.isUpI ? Icons.contact_page_outlined : Icons.account_balance,
            color: AppColors.primary,
          ),
        ),
        title: Text(account.displayName,
            style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
        subtitle: Text(
          [account.maskedDetails.replaceAll('\n', ' · '), if (account.isDefault) 'Default']
              .where((s) => s.isNotEmpty)
              .join(' · '),
          style: const TextStyle(color: AppColors.grey, fontSize: 12),
        ),
        trailing: selected
            ? const Icon(Icons.check_circle, color: AppColors.secondary)
            : (selectable
                ? const Icon(Icons.circle_outlined, color: AppColors.grey)
                : null),
      ),
    );
  }
}

class _NoVerifiedAccount extends StatelessWidget {
  final VoidCallback onAdd;

  const _NoVerifiedAccount({required this.onAdd});

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        color: AppColors.warning.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.warning.withValues(alpha: 0.3)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('No verified payout account',
              style: TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
          const SizedBox(height: 4),
          const Text(
            'Add a bank account or UPI and get it verified by an admin before you can withdraw.',
            style: TextStyle(color: AppColors.grey, fontSize: 13),
          ),
          const SizedBox(height: 8),
          TextButton(onPressed: onAdd, child: const Text('Manage payout accounts')),
        ],
      ),
    );
  }
}

class _UnverifiedGate extends StatelessWidget {
  final VoidCallback onGoVerify;
  final VoidCallback onRetry;

  const _UnverifiedGate({
    required this.onGoVerify,
    required this.onRetry,
  });

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(top: 48),
      child: Column(
        children: [
          const Icon(Icons.verified_user_outlined,
              size: 72, color: AppColors.grey),
          const SizedBox(height: 16),
          const Text('Verification required',
              style: TextStyle(fontSize: 20, fontWeight: FontWeight.bold)),
          const SizedBox(height: 8),
          const Text(
            'Complete your owner verification before requesting a withdrawal.',
            textAlign: TextAlign.center,
            style: TextStyle(color: AppColors.grey, fontSize: 14),
          ),
          const SizedBox(height: 20),
          CustomButton(text: 'Go to Verification', onPressed: onGoVerify),
          const SizedBox(height: 8),
          TextButton(onPressed: onRetry, child: const Text('Refresh')),
        ],
      ),
    );
  }
}

class _ErrorCard extends StatelessWidget {
  final String message;
  final VoidCallback onRetry;

  const _ErrorCard({required this.message, required this.onRetry});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(top: 48),
      child: Column(
        children: [
          const Icon(Icons.cloud_off_outlined, size: 64, color: AppColors.grey),
          const SizedBox(height: 16),
          Text(message,
              textAlign: TextAlign.center,
              style: const TextStyle(color: AppColors.grey, fontSize: 14)),
          const SizedBox(height: 16),
          CustomButton(
            text: 'Retry',
            isOutlined: true,
            width: 160,
            onPressed: onRetry,
          ),
        ],
      ),
    );
  }
}