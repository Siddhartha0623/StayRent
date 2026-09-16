import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:google_fonts/google_fonts.dart';
import '../../config/theme.dart';
import '../../models/service_request.dart';
import '../../providers/service_request_provider.dart';
import '../../services/service_request_service.dart';
import '../../utils/formatters.dart';
import '../../widgets/status_badge.dart';
import '../../widgets/custom_button.dart';

class RequestDetailScreen extends ConsumerStatefulWidget {
  final String requestId;
  const RequestDetailScreen({super.key, required this.requestId});

  @override
  ConsumerState<RequestDetailScreen> createState() =>
      _RequestDetailScreenState();
}

class _RequestDetailScreenState extends ConsumerState<RequestDetailScreen> {
  ServiceRequest? _request;
  bool _isLoading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadRequest();
  }

  Future<void> _loadRequest() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final service = ref.read(serviceRequestServiceProvider);
      final request = await service.getRequestDetail(widget.requestId);
      setState(() {
        _request = request;
        _isLoading = false;
      });
    } catch (e) {
      setState(() {
        _error = e.toString();
        _isLoading = false;
      });
    }
  }

  Future<void> _acceptRequest() async {
    if (_request == null) return;
    final controller = TextEditingController(
      text: (_request!.serviceAmount > 0)
          ? _request!.serviceAmount.toStringAsFixed(0)
          : '',
    );
    final double? amount = await showDialog<double>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Accept Request'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Text('Enter your service amount (₹)'),
            const SizedBox(height: 12),
            TextField(
              controller: controller,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: const InputDecoration(
                border: OutlineInputBorder(),
                hintText: 'e.g. 500',
              ),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Cancel'),
          ),
          ElevatedButton(
            onPressed: () {
              final value = double.tryParse(controller.text.trim());
              if (value == null || value <= 0) {
                ScaffoldMessenger.of(context).showSnackBar(
                  const SnackBar(content: Text('Please enter a valid amount.')),
                );
                return;
              }
              Navigator.pop(context, value);
            },
            child: const Text('Accept'),
          ),
        ],
      ),
    );
    if (amount == null) return;

    await ref
        .read(serviceRequestProvider.notifier)
        .accept(_request!.id.toString(), serviceAmount: amount);
    await _loadRequest();
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Request accepted!'),
          backgroundColor: AppColors.success,
        ),
      );
    }
  }

  Future<void> _completeService() async {
    if (_request == null) return;
    await ref
        .read(serviceRequestProvider.notifier)
        .complete(_request!.id.toString());
    await _loadRequest();
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Service completed!'),
          backgroundColor: AppColors.success,
        ),
      );
    }
  }

  Future<void> _cancelRequest() async {
    if (_request == null) return;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Cancel Request'),
        content: const Text('Are you sure you want to cancel this request?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('No'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Yes', style: TextStyle(color: AppColors.error)),
          ),
        ],
      ),
    );
    if (confirmed == true) {
      await ref
          .read(serviceRequestProvider.notifier)
          .cancel(_request!.id.toString());
      await _loadRequest();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        title: const Text('Request Details'),
        actions: [
          if (_request != null)
            IconButton(
              icon: const Icon(Icons.message_outlined),
              onPressed: () {
                context.push(
                  '/chat/${_request!.studentId}?name=${Uri.encodeComponent(_request!.studentName)}&receiverId=${_request!.studentId}',
                );
              },
            ),
        ],
      ),
      body: _isLoading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      const Icon(Icons.error_outline,
                          size: 48, color: AppColors.error),
                      const SizedBox(height: 16),
                      Text(_error!),
                      const SizedBox(height: 16),
                      ElevatedButton(
                        onPressed: _loadRequest,
                        child: const Text('Retry'),
                      ),
                    ],
                  ),
                )
              : _buildContent(),
      bottomNavigationBar:
          _request != null ? _buildActionButtons() : null,
    );
  }

  Widget _buildContent() {
    final request = _request!;
    return SingleChildScrollView(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _buildHeaderCard(request),
          const SizedBox(height: 16),
          _buildStudentInfo(request),
          const SizedBox(height: 16),
          if (request.propertyTitle != null) ...[
            _buildPropertyInfo(request),
            const SizedBox(height: 16),
          ],
          _buildAmountBreakdown(request),
          const SizedBox(height: 16),
          _buildStatusTimeline(request),
          const SizedBox(height: 24),
        ],
      ),
    );
  }

  Widget _buildHeaderCard(ServiceRequest request) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(14),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.05),
            blurRadius: 10,
            offset: const Offset(0, 2),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
                decoration: BoxDecoration(
                  color: AppColors.primary.withValues(alpha: 0.1),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text(
                  request.categoryName,
                  style: GoogleFonts.poppins(
                    fontSize: 12,
                    fontWeight: FontWeight.w500,
                    color: AppColors.primary,
                  ),
                ),
              ),
              const Spacer(),
              StatusBadge(status: request.status),
            ],
          ),
          const SizedBox(height: 12),
          Text(
            request.title,
            style: GoogleFonts.poppins(
              fontSize: 18,
              fontWeight: FontWeight.bold,
              color: AppColors.textPrimary,
            ),
          ),
          if (request.description != null &&
              request.description!.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(
              request.description!,
              style: GoogleFonts.poppins(
                fontSize: 14,
                color: AppColors.textSecondary,
                height: 1.5,
              ),
            ),
          ],
          const SizedBox(height: 12),
          Row(
            children: [
              const Icon(Icons.calendar_today_outlined,
                  size: 16, color: AppColors.textHint),
              const SizedBox(width: 6),
              Text(
                '${formatDisplayDate(request.scheduledDate)} at ${request.scheduledTime}',
                style: GoogleFonts.poppins(
                  fontSize: 13,
                  color: AppColors.textSecondary,
                ),
              ),
            ],
          ),
          const SizedBox(height: 4),
          Row(
            children: [
              const Icon(Icons.access_time, size: 16, color: AppColors.textHint),
              const SizedBox(width: 6),
              Text(
                'Requested ${formatTimeAgo(request.createdAt)}',
                style: GoogleFonts.poppins(
                  fontSize: 13,
                  color: AppColors.textSecondary,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildStudentInfo(ServiceRequest request) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(14),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.05),
            blurRadius: 10,
            offset: const Offset(0, 2),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Student Information',
            style: GoogleFonts.poppins(
              fontSize: 16,
              fontWeight: FontWeight.w600,
              color: AppColors.textPrimary,
            ),
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              CircleAvatar(
                radius: 22,
                backgroundColor: AppColors.primaryLight,
                child: Text(
                  request.studentName.isNotEmpty
                      ? request.studentName[0].toUpperCase()
                      : 'S',
                  style: GoogleFonts.poppins(
                    fontWeight: FontWeight.w600,
                    color: AppColors.primary,
                  ),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      request.studentName,
                      style: GoogleFonts.poppins(
                        fontSize: 15,
                        fontWeight: FontWeight.w600,
                        color: AppColors.textPrimary,
                      ),
                    ),
                    if (request.studentPhone != null)
                      Text(
                        request.studentPhone!,
                        style: GoogleFonts.poppins(
                          fontSize: 13,
                          color: AppColors.textSecondary,
                        ),
                      ),
                  ],
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildPropertyInfo(ServiceRequest request) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(14),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.05),
            blurRadius: 10,
            offset: const Offset(0, 2),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Property',
            style: GoogleFonts.poppins(
              fontSize: 16,
              fontWeight: FontWeight.w600,
              color: AppColors.textPrimary,
            ),
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              const Icon(Icons.home_outlined,
                  size: 20, color: AppColors.primary),
              const SizedBox(width: 8),
              Text(
                request.propertyTitle!,
                style: GoogleFonts.poppins(
                  fontSize: 14,
                  color: AppColors.textPrimary,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildAmountBreakdown(ServiceRequest request) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(14),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.05),
            blurRadius: 10,
            offset: const Offset(0, 2),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Payment Breakdown',
            style: GoogleFonts.poppins(
              fontSize: 16,
              fontWeight: FontWeight.w600,
              color: AppColors.textPrimary,
            ),
          ),
          const SizedBox(height: 12),
          _buildAmountRow('Service Amount',
              formatCurrency(request.serviceAmount), AppColors.textPrimary),
          const SizedBox(height: 8),
          _buildAmountRow(
            'Platform Commission (10%)',
            '- ${formatCurrency(request.platformCommission)}',
            AppColors.error,
          ),
          const Divider(height: 20),
          _buildAmountRow(
            'Your Payout',
            formatCurrency(request.providerPayout),
            AppColors.success,
            isBold: true,
          ),
        ],
      ),
    );
  }

  Widget _buildAmountRow(String label, String value, Color valueColor,
      {bool isBold = false}) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Text(
          label,
          style: GoogleFonts.poppins(
            fontSize: 14,
            fontWeight: isBold ? FontWeight.w600 : FontWeight.w400,
            color: AppColors.textSecondary,
          ),
        ),
        Text(
          value,
          style: GoogleFonts.poppins(
            fontSize: isBold ? 18 : 14,
            fontWeight: isBold ? FontWeight.bold : FontWeight.w600,
            color: valueColor,
          ),
        ),
      ],
    );
  }

  Widget _buildStatusTimeline(ServiceRequest request) {
    final statuses = [
      {'status': 'Pending', 'icon': Icons.pending, 'done': true},
      {
        'status': 'Accepted',
        'icon': Icons.check_circle_outline,
        'done': request.isAccepted ||
            request.isInProgress ||
            request.isCompleted
      },
      {
        'status': 'In Progress',
        'icon': Icons.play_circle_outline,
        'done': request.isInProgress || request.isCompleted
      },
      {
        'status': 'Completed',
        'icon': Icons.check_circle,
        'done': request.isCompleted
      },
    ];

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(14),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.05),
            blurRadius: 10,
            offset: const Offset(0, 2),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Status Timeline',
            style: GoogleFonts.poppins(
              fontSize: 16,
              fontWeight: FontWeight.w600,
              color: AppColors.textPrimary,
            ),
          ),
          const SizedBox(height: 16),
          ...statuses.asMap().entries.map((entry) {
            final index = entry.key;
            final item = entry.value;
            final isLast = index == statuses.length - 1;
            final isDone = item['done'] as bool;

            return Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Column(
                  children: [
                    Icon(
                      item['icon'] as IconData,
                      size: 22,
                      color: isDone ? AppColors.success : AppColors.textHint,
                    ),
                    if (!isLast)
                      Container(
                        width: 2,
                        height: 24,
                        color: isDone
                            ? AppColors.success.withValues(alpha: 0.5)
                            : AppColors.divider,
                      ),
                  ],
                ),
                const SizedBox(width: 12),
                Padding(
                  padding: const EdgeInsets.only(top: 2),
                  child: Text(
                    item['status'] as String,
                    style: GoogleFonts.poppins(
                      fontSize: 14,
                      fontWeight:
                          isDone ? FontWeight.w600 : FontWeight.w400,
                      color:
                          isDone ? AppColors.textPrimary : AppColors.textHint,
                    ),
                  ),
                ),
              ],
            );
          }),
        ],
      ),
    );
  }

  Widget? _buildActionButtons() {
    if (_request == null) return null;

    final request = _request!;
    List<Widget> buttons = [];

    if (request.isPending) {
      buttons.add(
        Expanded(
          child: CustomButton(
            text: 'Accept Request',
            onPressed: _acceptRequest,
          ),
        ),
      );
      buttons.add(const SizedBox(width: 12));
      buttons.add(
        Expanded(
          child: CustomButton(
            text: 'Decline',
            isOutlined: true,
            onPressed: _cancelRequest,
          ),
        ),
      );
    } else if (request.isAccepted) {
      buttons.add(
        Expanded(
          child: CustomButton(
            text: 'Complete Service',
            onPressed: _completeService,
          ),
        ),
      );
    }

    if (buttons.isEmpty) return null;

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.surface,
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.05),
            blurRadius: 10,
            offset: const Offset(0, -2),
          ),
        ],
      ),
      child: SafeArea(
        child: Row(children: buttons),
      ),
    );
  }
}
