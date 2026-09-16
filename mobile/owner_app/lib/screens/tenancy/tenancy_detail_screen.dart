import 'package:flutter/material.dart';
import '../../config/theme.dart';
import '../../models/tenancy.dart';
import '../../services/tenancy_service.dart';
import '../../utils/formatters.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/loading_shimmer.dart';

class TenancyDetailScreen extends StatefulWidget {
  final int id;
  const TenancyDetailScreen({super.key, required this.id});

  @override
  State<TenancyDetailScreen> createState() => _TenancyDetailScreenState();
}

class _TenancyDetailScreenState extends State<TenancyDetailScreen> {
  final TenancyService _service = TenancyService();

  OwnerTenancy? _tenancy;
  Object? _error;
  bool _loading = true;
  bool _completing = false;
  int? _reviewingExtId;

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
      final t = await _service.getTenancyDetail(widget.id);
      if (mounted) {
        setState(() {
          _tenancy = t;
          _loading = false;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _error = e;
          _loading = false;
        });
      }
    }
  }

  Future<void> _completeTenancy() async {
    if (_completing) return;
    setState(() => _completing = true);
    try {
      await _service.completeTenancy(widget.id);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Tenancy completed. Deposit refund settlement created.'),
            backgroundColor: AppColors.success,
          ),
        );
      }
      await _load();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(e.toString()), backgroundColor: AppColors.error),
        );
      }
    } finally {
      if (mounted) setState(() => _completing = false);
    }
  }

  Future<void> _reviewExtension(PaymentExtension ext, String action) async {
    if (_reviewingExtId != null) return;
    setState(() => _reviewingExtId = ext.id);
    try {
      await _service.reviewExtension(ext.id, action);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(action == 'approve'
                ? 'Extension approved. Extra installments added.'
                : 'Extension request rejected.'),
            backgroundColor: AppColors.success,
          ),
        );
      }
      await _load();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(e.toString()), backgroundColor: AppColors.error),
        );
      }
    } finally {
      if (mounted) setState(() => _reviewingExtId = null);
    }
  }

  Future<void> _showSettlementSheet() async {
    final result = await showModalBottomSheet<SettlementInput>(
      context: context,
      isScrollControlled: true,
      builder: (context) => const _SettlementSheet(),
    );
    if (result == null || !mounted) return;
    try {
      await _service.createSettlement(
        widget.id,
        type: result.type,
        direction: result.direction,
        amount: result.amount,
        note: result.note,
      );
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Settlement recorded.'),
            backgroundColor: AppColors.success,
          ),
        );
      }
      await _load();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(e.toString()), backgroundColor: AppColors.error),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Tenancy')),
      body: _buildBody(),
    );
  }

  Widget _buildBody() {
    if (_loading) return const LoadingShimmer();

    if (_error != null) {
      return EmptyState(
        icon: Icons.error_outline,
        title: 'Could not load tenancy',
        subtitle: _error.toString(),
      );
    }

    final t = _tenancy;
    if (t == null) {
      return const EmptyState(icon: Icons.home_work_outlined, title: 'Tenancy not found');
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          _buildHeader(t),
          const SizedBox(height: 20),
          Text('Rent Schedule', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
          const SizedBox(height: 12),
          ...t.schedule.map((i) => _buildInstallmentRow(i)),
          if (t.extensions.isNotEmpty) ...[
            const SizedBox(height: 20),
            Text('Extension Requests', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
            const SizedBox(height: 12),
            ...t.extensions.map((e) => _buildExtensionRow(e)),
          ],
          if (t.settlements.isNotEmpty) ...[
            const SizedBox(height: 20),
            Text('Settlements', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
            const SizedBox(height: 12),
            ...t.settlements.map((s) => _buildSettlementRow(s)),
          ],
          const SizedBox(height: 16),
          OutlinedButton.icon(
            onPressed: _completing ? null : _showSettlementSheet,
            icon: const Icon(Icons.receipt_long_outlined),
            label: const Text('Record Settlement'),
            style: OutlinedButton.styleFrom(foregroundColor: AppColors.primary),
          ),
          if (t.status == 'active') ...[
            const SizedBox(height: 24),
            CustomButton(
              text: _completing ? 'Completing...' : 'Complete Tenancy',
              onPressed: t.hasUnpaidRent || _completing ? null : _completeTenancy,
              isLoading: _completing,
            ),
            if (t.hasUnpaidRent)
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Text(
                  'All rent installments must be paid before completing the tenancy.',
                  textAlign: TextAlign.center,
                  style: TextStyle(fontSize: 12, color: AppColors.grey),
                ),
              ),
          ],
          const SizedBox(height: 16),
        ],
      ),
    );
  }

  Widget _buildHeader(OwnerTenancy t) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(t.propertyTitle, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
                _chip(t.status, _statusColor(t.status)),
              ],
            ),
            if (t.propertyCity.isNotEmpty)
              Text(t.propertyCity, style: TextStyle(fontSize: 13, color: AppColors.grey)),
            const SizedBox(height: 12),
            Text('Student: ${t.studentName}', style: const TextStyle(fontWeight: FontWeight.w500)),
            if (t.studentPhone != null)
              Text('Phone: ${Formatters.phone(t.studentPhone!)}',
                  style: TextStyle(fontSize: 13, color: AppColors.grey)),
            const SizedBox(height: 8),
            Text(
              '${Formatters.date(_iso(t.startDate))} - ${Formatters.date(_iso(t.endDate))}',
              style: TextStyle(fontSize: 13, color: AppColors.grey),
            ),
            const SizedBox(height: 4),
            Text('Plan: ${t.planLabel} · ${t.numMonths} months · ₹${t.rentPerMonth.toStringAsFixed(0)}/mo',
                style: TextStyle(fontSize: 13, color: AppColors.grey)),
            const SizedBox(height: 12),
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceAround,
              children: [
                _stat('Total Rent', Formatters.currency(t.totalRent)),
                _stat('Paid', Formatters.currency(t.rentPaid), color: AppColors.success),
                _stat('Due', Formatters.currency(t.rentDue), color: t.rentDue > 0 ? AppColors.error : AppColors.success),
                _stat('Deposit', Formatters.currency(t.depositAmount), color: AppColors.secondary),
              ],
            ),
            const SizedBox(height: 12),
            ClipRRect(
              borderRadius: BorderRadius.circular(4),
              child: LinearProgressIndicator(
                value: t.paymentPercent,
                minHeight: 6,
                backgroundColor: AppColors.lightGrey,
                valueColor: const AlwaysStoppedAnimation(AppColors.primary),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _stat(String label, String value, {Color? color}) {
    return Column(
      children: [
        Text(value,
            style: TextStyle(
              fontSize: 15,
              fontWeight: FontWeight.bold,
              color: color ?? AppColors.textPrimary,
            )),
        const SizedBox(height: 2),
        Text(label, style: TextStyle(fontSize: 11, color: AppColors.grey)),
      ],
    );
  }

  Widget _buildInstallmentRow(RentInstallment i) {
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Month ${i.month}',
                      style: const TextStyle(fontWeight: FontWeight.w600)),
                  Text('Due ${Formatters.date(_iso(i.dueDate))}',
                      style: TextStyle(fontSize: 12, color: AppColors.grey)),
                ],
              ),
            ),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(Formatters.currency(i.totalDue),
                      style: const TextStyle(fontWeight: FontWeight.bold, color: AppColors.primary)),
                  if (i.lateFee > 0)
                    Text('incl. ${Formatters.currency(i.lateFee)} late fee',
                        style: TextStyle(fontSize: 12, color: AppColors.error)),
                ],
              ),
            ),
            _chip(i.status, _statusColor(i.status)),
          ],
        ),
      ),
    );
  }

  Widget _buildSettlementRow(TenancySettlement s) {
    final color = s.isCredit ? AppColors.success : AppColors.error;
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        child: Row(
          children: [
            Icon(s.isCredit ? Icons.arrow_downward : Icons.arrow_upward, size: 18, color: color),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(s.typeLabel, style: const TextStyle(fontWeight: FontWeight.w600)),
                  if (s.note != null && s.note!.isNotEmpty)
                    Text(s.note!, maxLines: 2, overflow: TextOverflow.ellipsis,
                        style: TextStyle(fontSize: 12, color: AppColors.grey)),
                  Text(Formatters.dateTime(_iso(s.createdAt)),
                      style: TextStyle(fontSize: 11, color: AppColors.grey)),
                ],
              ),
            ),
            Text(
              '${s.isCredit ? '+' : '-'}${Formatters.currency(s.amount)}',
              style: TextStyle(fontWeight: FontWeight.bold, color: color),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildExtensionRow(PaymentExtension ext) {
    final isPending = ext.status == 'requested';
    final isReviewing = _reviewingExtId == ext.id;
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Request extension by ${ext.requestedDays} days',
                          style: const TextStyle(fontWeight: FontWeight.w600)),
                      Text('New end date: ${Formatters.date(_iso(ext.newEndDate))}',
                          style: TextStyle(fontSize: 12, color: AppColors.grey)),
                      if (ext.reason != null && ext.reason!.isNotEmpty)
                        Text(ext.reason!,
                            maxLines: 2, overflow: TextOverflow.ellipsis,
                            style: TextStyle(fontSize: 12, color: AppColors.grey)),
                    ],
                  ),
                ),
                _chip(ext.status, _statusColor(ext.status)),
              ],
            ),
            if (isPending) ...[
              const SizedBox(height: 12),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton(
                      onPressed: isReviewing ? null : () => _reviewExtension(ext, 'reject'),
                      style: OutlinedButton.styleFrom(foregroundColor: AppColors.error),
                      child: const Text('Reject'),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: ElevatedButton(
                      onPressed: isReviewing ? null : () => _reviewExtension(ext, 'approve'),
                      child: isReviewing
                          ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                          : const Text('Approve'),
                    ),
                  ),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _chip(String text, Color color) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Text(
        text.capitalize(),
        style: TextStyle(color: color, fontWeight: FontWeight.w600, fontSize: 12),
      ),
    );
  }

  Color _statusColor(String status) {
    switch (status) {
      case 'active': return AppColors.primary;
      case 'completed': return AppColors.success;
      case 'cancelled': return AppColors.error;
      case 'paid': return AppColors.success;
      case 'overdue': return AppColors.error;
      case 'pending': return AppColors.warning;
      case 'waived': return AppColors.grey;
      case 'requested': return AppColors.warning;
      case 'approved': return AppColors.success;
      case 'rejected': return AppColors.error;
      default: return AppColors.grey;
    }
  }

  String? _iso(DateTime? dt) => dt?.toIso8601String().split('T').first;
}

extension _StringCase on String {
  String capitalize() => isEmpty ? this : this[0].toUpperCase() + substring(1);
}

class SettlementInput {
  final String type;
  final String direction;
  final double amount;
  final String? note;

  SettlementInput({
    required this.type,
    required this.direction,
    required this.amount,
    this.note,
  });
}

class _SettlementSheet extends StatefulWidget {
  const _SettlementSheet();

  @override
  State<_SettlementSheet> createState() => _SettlementSheetState();
}

class _SettlementSheetState extends State<_SettlementSheet> {
  static const _types = [
    ('late_fee', 'Late Fee'),
    ('security_deposit', 'Security Deposit'),
    ('adjustment', 'Adjustment'),
  ];

  String _type = 'late_fee';
  String _direction = 'debit';
  final TextEditingController _amount = TextEditingController();
  final TextEditingController _note = TextEditingController();

  @override
  void dispose() {
    _amount.dispose();
    _note.dispose();
    super.dispose();
  }

  void _submit() {
    final amount = double.tryParse(_amount.text.trim());
    if (amount == null || amount <= 0) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Enter a valid amount')),
      );
      return;
    }
    Navigator.of(context).pop(SettlementInput(
      type: _type,
      direction: _direction,
      amount: amount,
      note: _note.text.trim().isEmpty ? null : _note.text.trim(),
    ));
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(
        left: 24,
        right: 24,
        top: 24,
        bottom: MediaQuery.of(context).viewInsets.bottom + 24,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Record Settlement',
              style: TextStyle(fontSize: 17, fontWeight: FontWeight.w600)),
          const SizedBox(height: 16),
          ..._types.map((t) {
            final isSelected = _type == t.$1;
            return Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: InkWell(
                onTap: () => setState(() => _type = t.$1),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(10),
                    border: Border.all(
                      color: isSelected ? AppColors.primary : AppColors.grey.withValues(alpha: 0.4),
                    ),
                    color: isSelected ? AppColors.primary.withValues(alpha: 0.06) : null,
                  ),
                  child: Row(
                    children: [
                      Icon(isSelected ? Icons.radio_button_checked : Icons.radio_button_off,
                          color: isSelected ? AppColors.primary : AppColors.grey, size: 18),
                      const SizedBox(width: 10),
                      Text(t.$2, style: const TextStyle(fontWeight: FontWeight.w500)),
                    ],
                  ),
                ),
              ),
            );
          }),
          const SizedBox(height: 8),
          SegmentedButton<String>(
            segments: const [
              ButtonSegment(value: 'debit', label: Text('Debit (charge)')),
              ButtonSegment(value: 'credit', label: Text('Credit (allowance)')),
            ],
            selected: {_direction},
            onSelectionChanged: (s) => setState(() => _direction = s.first),
          ),
          const SizedBox(height: 16),
          TextField(
            controller: _amount,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            decoration: const InputDecoration(labelText: 'Amount (₹)'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _note,
            maxLines: 2,
            decoration: const InputDecoration(labelText: 'Note (optional)'),
          ),
          const SizedBox(height: 20),
          SizedBox(
            width: double.infinity,
            child: ElevatedButton(
              onPressed: _submit,
              child: const Text('Record Settlement'),
            ),
          ),
        ],
      ),
    );
  }
}