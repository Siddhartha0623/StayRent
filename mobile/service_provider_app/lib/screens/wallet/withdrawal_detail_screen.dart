import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:google_fonts/google_fonts.dart';
import '../../config/theme.dart';
import '../../models/wallet.dart';
import '../../services/wallet_service.dart';
import '../../utils/formatters.dart';

class WithdrawalDetailScreen extends ConsumerStatefulWidget {
  final String withdrawalId;
  const WithdrawalDetailScreen({super.key, required this.withdrawalId});

  @override
  ConsumerState<WithdrawalDetailScreen> createState() =>
      _WithdrawalDetailScreenState();
}

class _WithdrawalDetailScreenState
    extends ConsumerState<WithdrawalDetailScreen> {
  Withdrawal? _withdrawal;
  String? _error;
  bool _loading = true;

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
      final id = int.tryParse(widget.withdrawalId);
      if (id == null) {
        throw Exception('Invalid withdrawal id');
      }
      final wd = await ref.read(walletServiceProvider).getWithdrawalDetail(id);
      if (mounted) setState(() => _withdrawal = wd);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        title: Text(
          'Withdrawal Details',
          style: GoogleFonts.poppins(
            fontSize: 20,
            fontWeight: FontWeight.w600,
          ),
        ),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? _buildError()
              : _withdrawal == null
                  ? const Center(child: Text('Not found'))
                  : _buildBody(_withdrawal!),
    );
  }

  Widget _buildError() {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.error_outline, color: AppColors.error, size: 48),
            const SizedBox(height: 12),
            Text(
              'Could not load withdrawal details',
              style: GoogleFonts.poppins(
                fontSize: 15,
                fontWeight: FontWeight.w600,
                color: AppColors.textPrimary,
              ),
            ),
            const SizedBox(height: 8),
            Text(
              _error!,
              textAlign: TextAlign.center,
              style: GoogleFonts.poppins(
                fontSize: 12,
                color: AppColors.textSecondary,
              ),
            ),
            const SizedBox(height: 20),
            OutlinedButton.icon(
              onPressed: _load,
              icon: const Icon(Icons.refresh, size: 18),
              label: Text(
                'Retry',
                style: GoogleFonts.poppins(fontWeight: FontWeight.w600),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildBody(Withdrawal wd) {
    final statusColor = _statusColor(wd.status);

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
                  'Requested Amount',
                  style: GoogleFonts.poppins(
                    fontSize: 13,
                    color: Colors.white.withValues(alpha: 0.8),
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  formatCurrency(wd.amount),
                  style: GoogleFonts.poppins(
                    fontSize: 30,
                    fontWeight: FontWeight.bold,
                    color: Colors.white,
                  ),
                ),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Text(
                      'Status: ',
                      style: GoogleFonts.poppins(
                        fontSize: 14,
                        color: Colors.white.withValues(alpha: 0.8),
                      ),
                    ),
                    Container(
                      padding: const EdgeInsets.symmetric(
                          horizontal: 10, vertical: 3),
                      decoration: BoxDecoration(
                        color: statusColor.withValues(alpha: 0.9),
                        borderRadius: BorderRadius.circular(8),
                      ),
                      child: Text(
                        wd.statusLabel,
                        style: GoogleFonts.poppins(
                          fontSize: 12,
                          fontWeight: FontWeight.w600,
                          color: Colors.white,
                        ),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          _buildInfoCard(wd),
        ],
      ),
    );
  }

  Widget _buildInfoCard(Withdrawal wd) {
    final isUpi = wd.method == 'upi';
    final destination = isUpi
        ? (wd.upiId ?? '-')
        : wd.accountNumber != null && wd.accountNumber!.isNotEmpty
            ? '${wd.bankName ?? ''} • ${wd.accountNumber}'
            : '-';

    return Container(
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
          _buildRow('Request ID', '#${wd.id}'),
          const Divider(height: 16),
          _buildRow('Withdrawal Method', wd.method.toUpperCase()),
          const Divider(height: 16),
          _buildRow(
            isUpi ? 'UPI ID' : 'Bank Account',
            destination,
            highlight: true,
          ),
          const Divider(height: 16),
          if (!isUpi) ...[
            _buildRow('Account Holder', wd.accountHolder ?? '-'),
            const Divider(height: 16),
            _buildRow('IFSC', wd.ifscCode ?? '-'),
            const Divider(height: 16),
          ] else ...[
            _buildRow('Account Holder', wd.accountHolder ?? '-'),
            const Divider(height: 16),
          ],
          _buildRow('Requested On', _formatDate(wd.requestedAt)),
          const Divider(height: 16),
          _buildRow('Processed On', _formatDate(wd.processedAt)),
          if (wd.referenceId != null && wd.referenceId!.isNotEmpty) ...[
            const Divider(height: 16),
            _buildRow(
              'Transaction Reference',
              wd.referenceId!,
              highlight: true,
            ),
          ],
          if (wd.adminRemark != null && wd.adminRemark!.isNotEmpty) ...[
            const Divider(height: 16),
            Align(
              alignment: Alignment.centerLeft,
              child: Text(
                'Admin Remark',
                style: GoogleFonts.poppins(
                  fontSize: 12,
                  color: AppColors.textSecondary,
                ),
              ),
            ),
            const SizedBox(height: 4),
            Text(
              wd.adminRemark!,
              style: GoogleFonts.poppins(
                fontSize: 14,
                color: AppColors.textPrimary,
                fontStyle: FontStyle.italic,
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildRow(String label, String value, {bool highlight = false}) {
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
              color: highlight ? AppColors.primary : AppColors.textPrimary,
            ),
          ),
        ),
      ],
    );
  }

  String _formatDate(DateTime? dt) {
    if (dt == null) return '—';
    return '${dt.day} ${_months[dt.month - 1]} ${dt.year}';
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

  static const List<String> _months = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
  ];
}
