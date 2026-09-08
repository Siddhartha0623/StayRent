import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../config/theme.dart';
import '../../config/constants.dart';
import '../../models/tenancy.dart';
import '../../services/tenancy_service.dart';
import '../../utils/formatters.dart';
import '../../widgets/badge_widget.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/loading_shimmer.dart';

class TenanciesScreen extends StatefulWidget {
  const TenanciesScreen({super.key});

  @override
  State<TenanciesScreen> createState() => _TenanciesScreenState();
}

class _TenanciesScreenState extends State<TenanciesScreen> {
  final TenancyService _service = TenancyService();
  late Future<List<Tenancy>> _future;

  @override
  void initState() {
    super.initState();
    _future = _service.getMyTenancies();
  }

  Future<void> _reload() async {
    final future = _service.getMyTenancies();
    setState(() => _future = future);
    await future;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('My Tenancy')),
      body: RefreshIndicator(
        onRefresh: _reload,
        child: FutureBuilder<List<Tenancy>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return ListView.builder(
                padding: const EdgeInsets.all(16),
                itemCount: 2,
                itemBuilder: (_, __) => LoadingShimmer.listItem(),
              );
            }

            if (snapshot.hasError) {
              return EmptyState(
                icon: Icons.error_outline,
                title: 'Could not load tenancy',
                message: snapshot.error.toString(),
              );
            }

            final tenancies = snapshot.data ?? [];
            if (tenancies.isEmpty) {
              return const EmptyState(
                icon: Icons.receipt_long,
                title: 'No active tenancy',
                message: 'Your rent schedule will appear here once your booking is confirmed.',
              );
            }

            return ListView.separated(
              padding: const EdgeInsets.all(16),
              itemCount: tenancies.length,
              separatorBuilder: (_, __) => const SizedBox(height: 12),
              itemBuilder: (context, index) => _buildTenancyCard(tenancies[index]),
            );
          },
        ),
      ),
    );
  }

  Widget _buildTenancyCard(Tenancy tenancy) {
    final progress = tenancy.paymentPercent;
    return GestureDetector(
      onTap: () => context.push('/tenancies/${tenancy.id}'),
      child: Container(
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(
          color: Theme.of(context).cardTheme.color,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: Theme.of(context).dividerTheme.color ?? AppColors.borderLight),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Expanded(
                  child: Text(
                    tenancy.propertyTitle,
                    style: Theme.of(context).textTheme.titleSmall,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                StatusBadge(status: tenancy.status),
              ],
            ),
            const SizedBox(height: 8),
            Text(
              '${Formatters.formatDate(tenancy.startDate)} - ${Formatters.formatDate(tenancy.endDate)}',
              style: Theme.of(context).textTheme.bodySmall,
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                Text(
                  '${tenancy.planLabel} · ${AppConstants.defaultCurrency}${tenancy.rentPerMonth.round()}/mo',
                  style: Theme.of(context).textTheme.bodySmall,
                ),
                const Spacer(),
                Text(
                  '${AppConstants.defaultCurrency}${tenancy.rentDue.round()} due',
                  style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                        color: tenancy.rentDue > 0 ? AppColors.error : AppColors.success,
                        fontWeight: FontWeight.w600,
                      ),
                ),
              ],
            ),
            const SizedBox(height: 12),
            ClipRRect(
              borderRadius: BorderRadius.circular(4),
              child: LinearProgressIndicator(
                value: progress,
                minHeight: 6,
                backgroundColor: AppColors.borderLight,
                valueColor: const AlwaysStoppedAnimation(AppColors.primary),
              ),
            ),
            const SizedBox(height: 6),
            Text(
              '${tenancy.rentPaid.round()} of ${tenancy.totalRent.round()} paid',
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ],
        ),
      ),
    );
  }
}