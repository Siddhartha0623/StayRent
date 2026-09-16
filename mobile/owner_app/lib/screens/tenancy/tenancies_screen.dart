import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../config/theme.dart';
import '../../models/tenancy.dart';
import '../../services/tenancy_service.dart';
import '../../utils/formatters.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/loading_shimmer.dart';

class TenanciesScreen extends StatefulWidget {
  const TenanciesScreen({super.key});

  @override
  State<TenanciesScreen> createState() => _TenanciesScreenState();
}

class _TenanciesScreenState extends State<TenanciesScreen>
    with SingleTickerProviderStateMixin {
  final TenancyService _service = TenancyService();
  late TabController _tabController;

  bool _loading = true;
  Object? _error;
  List<OwnerTenancy> _tenancies = [];

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: 3, vsync: this);
    _load();
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final items = await _service.getTenancies();
      if (mounted) {
        setState(() {
          _tenancies = items;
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

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Tenancies'),
        bottom: TabBar(
          controller: _tabController,
          labelColor: AppColors.primary,
          unselectedLabelColor: AppColors.grey,
          indicatorColor: AppColors.primary,
          tabs: const [
            Tab(text: 'Active'),
            Tab(text: 'Completed'),
            Tab(text: 'Cancelled'),
          ],
        ),
      ),
      body: _buildBody(),
    );
  }

  Widget _buildBody() {
    if (_loading) return const LoadingShimmer();

    if (_error != null) {
      return EmptyState(
        icon: Icons.error_outline,
        title: 'Could not load tenancies',
        subtitle: _error.toString(),
      );
    }

    return TabBarView(
      controller: _tabController,
      children: ['active', 'completed', 'cancelled'].map((status) {
        final filtered = _tenancies.where((t) => t.status == status).toList();
        if (filtered.isEmpty) {
          return EmptyState(
            icon: Icons.home_work_outlined,
            title: 'No $status tenancies',
            subtitle: status == 'active' ? 'Confirmed bookings become tenancies once the student pays' : '',
          );
        }
        return RefreshIndicator(
          onRefresh: _load,
          child: ListView.builder(
            padding: const EdgeInsets.all(12),
            itemCount: filtered.length,
            itemBuilder: (context, i) => _buildTenancyCard(filtered[i]),
          ),
        );
      }).toList(),
    );
  }

  Widget _buildTenancyCard(OwnerTenancy t) {
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: () => context.push('/tenancy/${t.id}'),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  CircleAvatar(
                    backgroundColor: AppColors.primary.withValues(alpha: 0.1),
                    child: Text(
                      t.studentName.isNotEmpty ? t.studentName[0].toUpperCase() : '?',
                      style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.bold),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(t.studentName, style: const TextStyle(fontWeight: FontWeight.w600)),
                        Text(t.propertyTitle, style: TextStyle(fontSize: 13, color: AppColors.grey)),
                      ],
                    ),
                  ),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                    decoration: BoxDecoration(
                      color: _statusColor(t.status).withValues(alpha: 0.1),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Text(
                      t.status.capitalize(),
                      style: TextStyle(color: _statusColor(t.status), fontWeight: FontWeight.w600, fontSize: 12),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              Text(
                '${Formatters.date(_iso(t.startDate))} - ${Formatters.date(_iso(t.endDate))}  ·  ${t.planLabel}',
                style: TextStyle(fontSize: 13, color: AppColors.grey),
              ),
              const SizedBox(height: 8),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    '${Formatters.currency(t.rentPaid)} of ${Formatters.currency(t.totalRent)} paid',
                    style: TextStyle(fontSize: 13, color: AppColors.grey),
                  ),
                  Text(
                    t.rentDue > 0 ? '${Formatters.currency(t.rentDue)} due' : 'All paid',
                    style: TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w600,
                      color: t.rentDue > 0 ? AppColors.error : AppColors.success,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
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
      ),
    );
  }

  Color _statusColor(String status) {
    switch (status) {
      case 'active': return AppColors.primary;
      case 'completed': return AppColors.success;
      case 'cancelled': return AppColors.error;
      default: return AppColors.grey;
    }
  }

  String? _iso(DateTime? dt) => dt?.toIso8601String().split('T').first;
}

extension _StringCase on String {
  String capitalize() => isEmpty ? this : this[0].toUpperCase() + substring(1);
}