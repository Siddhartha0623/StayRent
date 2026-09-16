import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:google_fonts/google_fonts.dart';
import '../../config/theme.dart';
import '../../models/wallet.dart';
import '../../providers/wallet_provider.dart';
import '../../services/wallet_service.dart';
import '../../utils/formatters.dart';
import '../../utils/validators.dart';
import '../../widgets/custom_text_field.dart';
import '../../widgets/custom_button.dart';

class WithdrawalScreen extends ConsumerStatefulWidget {
  const WithdrawalScreen({super.key});

  @override
  ConsumerState<WithdrawalScreen> createState() => _WithdrawalScreenState();
}

class _WithdrawalScreenState extends ConsumerState<WithdrawalScreen> {
  final _formKey = GlobalKey<FormState>();
  final _amountController = TextEditingController();
  final _upiIdController = TextEditingController();
  final _upiHolderController = TextEditingController();
  final _bankNameController = TextEditingController();
  final _accountHolderController = TextEditingController();
  final _accountNumberController = TextEditingController();
  final _ifscController = TextEditingController();

  String _method = 'bank';
  bool _submitting = false;
  bool _confirming = false;
  bool _submitted = false;
  String? _submitError;
  double? _newBalance;
  int? _withdrawalId;

  WalletSummary? _wallet;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadWallet());
  }

  Future<void> _loadWallet() async {
    final svc = ref.read(walletServiceProvider);
    try {
      final summary = await svc.getOverview();
      if (mounted) setState(() => _wallet = summary);
    } catch (_) {}
  }

  @override
  void dispose() {
    _amountController.dispose();
    _upiIdController.dispose();
    _upiHolderController.dispose();
    _bankNameController.dispose();
    _accountHolderController.dispose();
    _accountNumberController.dispose();
    _ifscController.dispose();
    super.dispose();
  }

  void _stepToConfirmation() {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _confirming = true;
      _submitError = null;
    });
  }

  void _backToEdit() {
    setState(() => _confirming = false);
  }

  Future<void> _submit() async {
    setState(() {
      _submitting = true;
      _submitError = null;
    });

    try {
      final svc = ref.read(walletServiceProvider);
      final amount = double.parse(_amountController.text.trim());
      final result = await svc.requestWithdrawal(
        amount: amount,
        method: _method,
        upiId: _method == 'upi' ? _upiIdController.text.trim() : null,
        upiHolder: _method == 'upi' ? _upiHolderController.text.trim() : null,
        bankName: _method == 'bank' ? _bankNameController.text.trim() : null,
        accountHolder:
            _method == 'bank' ? _accountHolderController.text.trim() : null,
        accountNumber:
            _method == 'bank' ? _accountNumberController.text.trim() : null,
        ifscCode: _method == 'bank' ? _ifscController.text.trim() : null,
      );
      if (mounted) {
        setState(() {
          _submitted = true;
          _withdrawalId = result['id'];
          _newBalance = (result['new_balance'] ?? 0).toDouble();
          _submitting = false;
        });
        ref.read(walletProvider.notifier).refreshAll();
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _submitting = false;
          _submitError = e.toString();
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_submitted) return _buildSuccess();

    final balance = _wallet?.balance ?? 0;

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        title: Text(
          'Withdraw Money',
          style: GoogleFonts.poppins(
            fontSize: 20,
            fontWeight: FontWeight.w600,
          ),
        ),
      ),
      body: _confirming
          ? _buildConfirmation()
          : SingleChildScrollView(
              padding: const EdgeInsets.all(16),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    _buildBalanceCard(balance),
                    const SizedBox(height: 24),
                    Text(
                      'Amount',
                      style: GoogleFonts.poppins(
                        fontSize: 16,
                        fontWeight: FontWeight.w600,
                        color: AppColors.textPrimary,
                      ),
                    ),
                    const SizedBox(height: 8),
                    CustomTextField(
                      label: 'Enter amount',
                      controller: _amountController,
                      keyboardType:
                          const TextInputType.numberWithOptions(decimal: true),
                      prefixIcon: Icons.currency_rupee,
                      validator: (v) {
                        if (v == null || v.trim().isEmpty)
                          return 'Amount is required';
                        final amt = double.tryParse(v.trim());
                        if (amt == null || amt <= 0)
                          return 'Enter a valid amount';
                        if (amt < 100) return 'Minimum withdrawal is ₹100';
                        if (amt > balance)
                          return 'Amount exceeds available balance';
                        return null;
                      },
                    ),
                    const SizedBox(height: 24),
                    Text(
                      'Payment Method',
                      style: GoogleFonts.poppins(
                        fontSize: 16,
                        fontWeight: FontWeight.w600,
                        color: AppColors.textPrimary,
                      ),
                    ),
                    const SizedBox(height: 8),
                    _buildMethodToggle(),
                    const SizedBox(height: 16),
                    if (_method == 'upi') ..._buildUpiFields(),
                    if (_method == 'bank') ..._buildBankFields(),
                    const SizedBox(height: 24),
                    if (_submitError != null)
                      Container(
                        margin: const EdgeInsets.only(bottom: 16),
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: AppColors.error.withValues(alpha: 0.1),
                          borderRadius: BorderRadius.circular(12),
                        ),
                        child: Row(
                          children: [
                            const Icon(Icons.error_outline,
                                color: AppColors.error, size: 20),
                            const SizedBox(width: 8),
                            Expanded(
                              child: Text(
                                _submitError!,
                                style: GoogleFonts.poppins(
                                    color: AppColors.error, fontSize: 13),
                              ),
                            ),
                          ],
                        ),
                      ),
                    CustomButton(
                      text: 'Request Withdrawal',
                      onPressed: _stepToConfirmation,
                      icon: Icons.send,
                    ),
                  ],
                ),
              ),
            ),
    );
  }

  Widget _buildConfirmation() {
    final amount = double.tryParse(_amountController.text.trim()) ?? 0;
    final isUpi = _method == 'upi';
    final destination = isUpi
        ? _upiIdController.text.trim()
        : '${_bankNameController.text.trim()} •••• ${_accountNumberController.text.trim()}';

    return SingleChildScrollView(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(20),
            decoration: BoxDecoration(
              gradient: LinearGradient(
                colors: [AppColors.primary, AppColors.primaryDark],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
              borderRadius: BorderRadius.circular(16),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Confirm Your Withdrawal',
                  style: GoogleFonts.poppins(
                    fontSize: 18,
                    fontWeight: FontWeight.w700,
                    color: Colors.white,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  'Please review the details before submitting',
                  style: GoogleFonts.poppins(
                    fontSize: 13,
                    color: Colors.white.withValues(alpha: 0.8),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              color: AppColors.surface,
              borderRadius: BorderRadius.circular(16),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withValues(alpha: 0.04),
                  blurRadius: 8,
                  offset: const Offset(0, 2),
                ),
              ],
            ),
            child: Column(
              children: [
                _buildConfirmRow('Amount', formatCurrency(amount)),
                const Divider(height: 20),
                _buildConfirmRow(
                  'Withdrawal Method',
                  isUpi ? 'UPI' : 'Bank Account',
                ),
                const Divider(height: 20),
                _buildConfirmRow(
                    isUpi ? 'UPI ID' : 'Bank Account', destination),
                if (_accountHolderController.text.isNotEmpty ||
                    _upiHolderController.text.isNotEmpty) ...[
                  const Divider(height: 20),
                  _buildConfirmRow(
                    'Account Holder',
                    (isUpi ? _upiHolderController : _accountHolderController)
                        .text
                        .trim(),
                  ),
                ],
                if (isUpi == false && _ifscController.text.isNotEmpty) ...[
                  const Divider(height: 20),
                  _buildConfirmRow('IFSC Code', _ifscController.text.trim()),
                ],
              ],
            ),
          ),
          const SizedBox(height: 8),
          if (_submitError != null)
            Container(
              margin: const EdgeInsets.only(bottom: 8),
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: AppColors.error.withValues(alpha: 0.1),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Text(
                _submitError!,
                style:
                    GoogleFonts.poppins(color: AppColors.error, fontSize: 13),
              ),
            ),
          const SizedBox(height: 16),
          CustomButton(
            text: 'Confirm & Submit',
            onPressed: _submitting ? null : _submit,
            isLoading: _submitting,
            icon: Icons.check_circle_outline,
          ),
          const SizedBox(height: 12),
          CustomButton(
            text: 'Edit Details',
            onPressed: _submitting ? null : _backToEdit,
            isOutlined: true,
            icon: Icons.edit,
          ),
        ],
      ),
    );
  }

  Widget _buildConfirmRow(String label, String value) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(
          flex: 2,
          child: Text(
            label,
            style: GoogleFonts.poppins(
              fontSize: 13,
              color: AppColors.textSecondary,
            ),
          ),
        ),
        Expanded(
          flex: 3,
          child: Text(
            value,
            textAlign: TextAlign.right,
            style: GoogleFonts.poppins(
              fontSize: 14,
              fontWeight: FontWeight.w600,
              color: AppColors.textPrimary,
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildBalanceCard(double balance) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        gradient: LinearGradient(
          colors: [AppColors.primary, AppColors.primaryDark],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(16),
        boxShadow: [
          BoxShadow(
            color: AppColors.primary.withValues(alpha: 0.3),
            blurRadius: 12,
            offset: const Offset(0, 4),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Available Balance',
            style: GoogleFonts.poppins(
              fontSize: 14,
              color: Colors.white.withValues(alpha: 0.8),
            ),
          ),
          const SizedBox(height: 4),
          Text(
            formatCurrency(balance),
            style: GoogleFonts.poppins(
              fontSize: 32,
              fontWeight: FontWeight.bold,
              color: Colors.white,
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildMethodToggle() {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        children: [
          Expanded(
            child: GestureDetector(
              onTap: () => setState(() => _method = 'upi'),
              child: Container(
                padding: const EdgeInsets.symmetric(vertical: 12),
                decoration: BoxDecoration(
                  color:
                      _method == 'upi' ? AppColors.primary : Colors.transparent,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Icon(
                      Icons.phone_android,
                      size: 18,
                      color: _method == 'upi'
                          ? Colors.white
                          : AppColors.textSecondary,
                    ),
                    const SizedBox(width: 6),
                    Text(
                      'UPI',
                      style: GoogleFonts.poppins(
                        fontSize: 14,
                        fontWeight: FontWeight.w600,
                        color: _method == 'upi'
                            ? Colors.white
                            : AppColors.textSecondary,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
          Expanded(
            child: GestureDetector(
              onTap: () => setState(() => _method = 'bank'),
              child: Container(
                padding: const EdgeInsets.symmetric(vertical: 12),
                decoration: BoxDecoration(
                  color: _method == 'bank'
                      ? AppColors.primary
                      : Colors.transparent,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Icon(
                      Icons.account_balance,
                      size: 18,
                      color: _method == 'bank'
                          ? Colors.white
                          : AppColors.textSecondary,
                    ),
                    const SizedBox(width: 6),
                    Text(
                      'Bank Transfer',
                      style: GoogleFonts.poppins(
                        fontSize: 14,
                        fontWeight: FontWeight.w600,
                        color: _method == 'bank'
                            ? Colors.white
                            : AppColors.textSecondary,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  List<Widget> _buildUpiFields() {
    return [
      CustomTextField(
        label: 'UPI ID (VPA)',
        controller: _upiIdController,
        prefixIcon: Icons.alternate_email,
        hintText: 'e.g. 9876543210@paytm',
        validator: (v) {
          if (v == null || v.trim().isEmpty) return 'UPI ID is required';
          if (!RegExp(r'^[a-zA-Z0-9._-]+@[a-zA-Z][a-zA-Z0-9._-]*$')
              .hasMatch(v.trim())) {
            return 'Enter a valid UPI ID (e.g. name@bank)';
          }
          return null;
        },
      ),
      const SizedBox(height: 12),
      CustomTextField(
        label: 'Account Holder Name',
        controller: _upiHolderController,
        prefixIcon: Icons.person_outline,
        validator: Validators.required,
      ),
    ];
  }

  List<Widget> _buildBankFields() {
    return [
      CustomTextField(
        label: 'Bank Name',
        controller: _bankNameController,
        prefixIcon: Icons.account_balance_outlined,
        validator: Validators.required,
      ),
      const SizedBox(height: 12),
      CustomTextField(
        label: 'Account Holder Name',
        controller: _accountHolderController,
        prefixIcon: Icons.person_outline,
        validator: Validators.required,
      ),
      const SizedBox(height: 12),
      CustomTextField(
        label: 'Account Number',
        controller: _accountNumberController,
        prefixIcon: Icons.numbers,
        keyboardType: TextInputType.number,
        validator: Validators.required,
      ),
      const SizedBox(height: 12),
      CustomTextField(
        label: 'IFSC Code',
        controller: _ifscController,
        prefixIcon: Icons.code,
        hintText: 'e.g. SBIN0000001',
        validator: (v) {
          if (v == null || v.trim().isEmpty) return 'IFSC code is required';
          if (v.trim().length < 6) return 'Enter a valid IFSC code';
          return null;
        },
      ),
    ];
  }

  Widget _buildSuccess() {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        title: Text(
          'Withdrawal Requested',
          style: GoogleFonts.poppins(
            fontSize: 20,
            fontWeight: FontWeight.w600,
          ),
        ),
        automaticallyImplyLeading: false,
      ),
      body: Center(
        child: Padding(
          padding: const EdgeInsets.all(32),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Container(
                width: 80,
                height: 80,
                decoration: BoxDecoration(
                  color: AppColors.success.withValues(alpha: 0.1),
                  shape: BoxShape.circle,
                ),
                child: const Icon(
                  Icons.check_circle_outline,
                  color: AppColors.success,
                  size: 48,
                ),
              ),
              const SizedBox(height: 24),
              Text(
                'Withdrawal Requested',
                style: GoogleFonts.poppins(
                  fontSize: 22,
                  fontWeight: FontWeight.bold,
                  color: AppColors.textPrimary,
                ),
              ),
              const SizedBox(height: 8),
              Text(
                'Status: Pending',
                style: GoogleFonts.poppins(
                  fontSize: 16,
                  fontWeight: FontWeight.w500,
                  color: AppColors.pending,
                ),
              ),
              const SizedBox(height: 16),
              if (_withdrawalId != null)
                Text(
                  'Request ID: #$_withdrawalId',
                  style: GoogleFonts.poppins(
                    fontSize: 14,
                    fontWeight: FontWeight.w600,
                    color: AppColors.textPrimary,
                  ),
                ),
              if (_withdrawalId != null) const SizedBox(height: 8),
              if (_newBalance != null)
                Text(
                  'New Balance: ${formatCurrency(_newBalance!)}',
                  style: GoogleFonts.poppins(
                    fontSize: 14,
                    color: AppColors.textSecondary,
                  ),
                ),
              const SizedBox(height: 8),
              Text(
                'Your withdrawal request has been submitted and is pending admin review.',
                textAlign: TextAlign.center,
                style: GoogleFonts.poppins(
                  fontSize: 14,
                  color: AppColors.textSecondary,
                ),
              ),
              const SizedBox(height: 32),
              CustomButton(
                text: 'Done',
                onPressed: () {
                  ref.read(walletProvider.notifier).refreshAll();
                  context.go('/earnings');
                },
              ),
              const SizedBox(height: 12),
              CustomButton(
                text: 'View Withdrawal History',
                onPressed: () {
                  context.push('/withdrawal-history');
                },
                isOutlined: true,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
