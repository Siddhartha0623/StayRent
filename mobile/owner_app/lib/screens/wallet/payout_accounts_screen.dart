import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../config/theme.dart';
import '../../models/owner_wallet.dart';
import '../../providers/wallet_provider.dart';
import '../../services/api_service.dart';
import '../../widgets/badge_widget.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/custom_text_field.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/loading_shimmer.dart';

class PayoutAccountsScreen extends ConsumerStatefulWidget {
  const PayoutAccountsScreen({super.key});

  @override
  ConsumerState<PayoutAccountsScreen> createState() => _PayoutAccountsScreenState();
}

class _PayoutAccountsScreenState extends ConsumerState<PayoutAccountsScreen> {
  @override
  void initState() {
    super.initState();
    final notifier = ref.read(walletProvider.notifier);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        notifier.fetchAccounts();
        notifier.fetchBalance();
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final wallet = ref.watch(walletProvider);
    final active = wallet.accounts.where((a) => a.isActive).toList();

    return Scaffold(
      appBar: AppBar(title: const Text('Payout Accounts')),
      body: RefreshIndicator(
        onRefresh: () => ref.read(walletProvider.notifier).fetchAccounts(),
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.all(16),
          children: [
            if (wallet.isLoading && wallet.accounts.isEmpty)
              const LoadingShimmer()
            else if (wallet.error != null && wallet.accounts.isEmpty)
              _AccountsError(
                message: wallet.error!,
                onRetry: () {
                  ref.read(walletProvider.notifier).fetchAccounts();
                  ref.read(walletProvider.notifier).fetchBalance();
                },
              )
            else if (active.isEmpty)
              const Padding(
                padding: EdgeInsets.only(top: 24),
                child: EmptyState(
                  icon: Icons.account_balance_wallet_outlined,
                  title: 'No payout accounts yet',
                  subtitle: 'Add a bank account or UPI ID to withdraw your earnings',
                ),
              )
            else ...[
              ...active.map(_accountCard),
              const SizedBox(height: 8),
            ],
            const SizedBox(height: 12),
            CustomButton(
              text: 'Add Bank Account',
              isOutlined: true,
              onPressed: () => _showAddSheet(method: 'bank'),
            ),
            const SizedBox(height: 12),
            CustomButton(
              text: 'Add UPI',
              isOutlined: true,
              onPressed: () => _showAddSheet(method: 'upi'),
            ),
            const SizedBox(height: 24),
            const Text(
              'Payout accounts are masked for your privacy and must be verified by an admin before they can be used for withdrawals.',
              textAlign: TextAlign.center,
              style: TextStyle(color: AppColors.grey, fontSize: 12),
            ),
          ],
        ),
      ),
    );
  }

  Widget _accountCard(OwnerPayoutAccount account) {
    final isValidated = account.isVerified;
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Container(
                  padding: const EdgeInsets.all(10),
                  decoration: BoxDecoration(
                    color: (account.isUpI ? AppColors.primary : AppColors.secondary)
                        .withValues(alpha: 0.1),
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: Icon(
                    account.isUpI
                        ? Icons.contact_page_outlined
                        : Icons.account_balance,
                    color: account.isUpI ? AppColors.primary : AppColors.secondary,
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(account.displayName,
                          style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15)),
                      const SizedBox(height: 2),
                      Text(
                        account.maskedDetails.isNotEmpty
                            ? account.maskedDetails
                            : account.methodLabel,
                        style: const TextStyle(color: AppColors.grey, fontSize: 13),
                      ),
                      if (account.holderName.isNotEmpty) ...[
                        const SizedBox(height: 2),
                        Text(account.holderName,
                            style: const TextStyle(color: AppColors.grey, fontSize: 12)),
                      ],
                    ],
                  ),
                ),
                Wrap(
                  spacing: 4,
                  children: [
                    if (account.isDefault)
                      const BadgeWidget(text: 'Default', color: AppColors.primary),
                    BadgeWidget(
                      text: isValidated ? 'Verified' : 'Awaiting review',
                      color: isValidated ? AppColors.success : AppColors.warning,
                    ),
                  ],
                ),
              ],
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                if (!account.isDefault)
                  TextButton(
                    onPressed: () => _setDefault(account),
                    child: const Text('Set as default'),
                  )
                else
                  const SizedBox.shrink(),
                const Spacer(),
                TextButton(
                  onPressed: () => _confirmRemove(account),
                  style: TextButton.styleFrom(foregroundColor: AppColors.error),
                  child: const Text('Remove'),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _setDefault(OwnerPayoutAccount account) async {
    try {
      await ref.read(walletProvider.notifier).setDefaultPayoutAccount(account.id);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Default payout account updated.'),
          backgroundColor: AppColors.secondary));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppColors.error));
    }
  }

  Future<void> _confirmRemove(OwnerPayoutAccount account) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Remove payout account?'),
        content: const Text(
            'This account will be removed from your wallet. Existing withdrawals keep their payout details.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Remove', style: TextStyle(color: AppColors.error)),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    try {
      await ref.read(walletProvider.notifier).removePayoutAccount(account.id);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Payout account removed.'), backgroundColor: AppColors.secondary));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppColors.error));
    }
  }

  void _showAddSheet({required String method}) {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (_) => Padding(
        padding: EdgeInsets.only(
          bottom: MediaQuery.of(context).viewInsets.bottom,
        ),
        child: _AddPayoutAccountSheet(method: method),
      ),
    );
  }
}

class _AddPayoutAccountSheet extends ConsumerStatefulWidget {
  final String method;

  const _AddPayoutAccountSheet({required this.method});

  @override
  ConsumerState<_AddPayoutAccountSheet> createState() => _AddPayoutAccountSheetState();
}

class _AddPayoutAccountSheetState extends ConsumerState<_AddPayoutAccountSheet> {
  final _formKey = GlobalKey<FormState>();
  final _bankName = TextEditingController();
  final _holder = TextEditingController();
  final _accountNumber = TextEditingController();
  final _ifsc = TextEditingController();
  final _upiId = TextEditingController();
  final _label = TextEditingController();
  bool _saving = false;

  bool get isBank => widget.method == 'bank';

  @override
  void dispose() {
    _bankName.dispose();
    _holder.dispose();
    _accountNumber.dispose();
    _ifsc.dispose();
    _upiId.dispose();
    _label.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
      decoration: const BoxDecoration(
        color: AppColors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      child: SafeArea(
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
              Text(isBank ? 'Add Bank Account' : 'Add UPI',
                  style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
              const SizedBox(height: 16),
              Form(
                key: _formKey,
                child: Column(
                  children: [
                    if (isBank) ...[
                      CustomTextField(
                        controller: _bankName,
                        label: 'Bank Name *',
                        prefixIcon: Icons.account_balance,
                        validator: (v) => (v == null || v.trim().isEmpty)
                            ? 'Bank name is required'
                            : null,
                      ),
                      const SizedBox(height: 12),
                      CustomTextField(
                        controller: _holder,
                        label: 'Account Holder Name *',
                        prefixIcon: Icons.person_outline,
                        validator: (v) => (v == null || v.trim().isEmpty)
                            ? 'Account holder name is required'
                            : null,
                      ),
                      const SizedBox(height: 12),
                      CustomTextField(
                        controller: _accountNumber,
                        label: 'Account Number *',
                        prefixIcon: Icons.numbers,
                        keyboardType: TextInputType.number,
                        inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                        validator: (v) {
                          final value = v?.trim() ?? '';
                          if (!RegExp(r'^\d{6,20}$').hasMatch(value)) {
                            return 'Account number must be 6 to 20 digits';
                          }
                          return null;
                        },
                      ),
                      const SizedBox(height: 12),
                      CustomTextField(
                        controller: _ifsc,
                        label: 'IFSC Code *',
                        prefixIcon: Icons.pin_outlined,
                        inputFormatters: [
                          FilteringTextInputFormatter.allow(RegExp(r'[A-Za-z0-9]')),
                        ],
                        onChanged: (_) {},
                        validator: (v) {
                          final value = (v ?? '').trim().toUpperCase();
                          if (!RegExp(r'^[A-Z]{4}0[A-Z0-9]{6}$').hasMatch(value)) {
                            return 'Invalid IFSC code (expected e.g. SBIN0001234)';
                          }
                          return null;
                        },
                      ),
                    ] else ...[
                      CustomTextField(
                        controller: _upiId,
                        label: 'UPI ID *',
                        prefixIcon: Icons.alternate_email,
                        validator: (v) {
                          final value = (v ?? '').trim().toLowerCase();
                          if (!RegExp(r'^[a-z0-9._-]+@[a-z][a-z0-9._-]*$').hasMatch(value)) {
                            return 'Invalid UPI ID (expected user@provider)';
                          }
                          return null;
                        },
                      ),
                      const SizedBox(height: 12),
                      CustomTextField(
                        controller: _holder,
                        label: 'Account Holder Name *',
                        prefixIcon: Icons.person_outline,
                        validator: (v) => (v == null || v.trim().isEmpty)
                            ? 'Account holder name is required'
                            : null,
                      ),
                    ],
                    const SizedBox(height: 12),
                    CustomTextField(
                      controller: _label,
                      label: 'Label (optional)',
                      prefixIcon: Icons.label_outline,
                      maxLines: 1,
                      validator: (v) => (v != null && v.length > 60)
                          ? 'Label must be 60 characters or fewer'
                          : null,
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 20),
              CustomButton(
                text: _saving ? 'Saving…' : isBank ? 'Add Bank Account' : 'Add UPI',
                isLoading: _saving,
                onPressed: _saving ? null : _submit,
              ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _submit() async {
    if (_saving) return;
    if (!(_formKey.currentState?.validate() ?? false)) return;

    final payload = <String, dynamic>{
      'method': widget.method,
      if (_label.text.trim().isNotEmpty) 'label': _label.text.trim(),
    };
    if (isBank) {
      payload['bank_name'] = _bankName.text.trim();
      payload['account_holder'] = _holder.text.trim();
      payload['account_number'] = _accountNumber.text.trim();
      payload['ifsc_code'] = _ifsc.text.trim().toUpperCase();
    } else {
      payload['upi_id'] = _upiId.text.trim().toLowerCase();
      payload['upi_holder'] = _holder.text.trim();
    }

    setState(() => _saving = true);
    try {
      await ref.read(walletProvider.notifier).addPayoutAccount(payload);
      if (!mounted) return;
      Navigator.pop(context);
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text(
              'Payout account added. It must be verified by an admin before it can be used for a withdrawal.'),
          backgroundColor: AppColors.secondary),
      );
    } on ApiException catch (e) {
      if (!mounted) return;
      final errors = e.errors;
      String message = e.message;
      if (errors != null && errors.isNotEmpty) {
        final fieldMessages = errors.values.whereType<String>();
        if (fieldMessages.isNotEmpty) message = fieldMessages.join('\n');
      }
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(message), backgroundColor: AppColors.error));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppColors.error));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }
}

class _AccountsError extends StatelessWidget {
  final String message;
  final VoidCallback onRetry;

  const _AccountsError({required this.message, required this.onRetry});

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
          CustomButton(text: 'Retry', isOutlined: true, width: 160, onPressed: onRetry),
        ],
      ),
    );
  }
}