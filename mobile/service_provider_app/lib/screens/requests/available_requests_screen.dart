import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:google_fonts/google_fonts.dart';
import '../../config/theme.dart';
import '../../models/service_category.dart';
import '../../providers/service_request_provider.dart';
import '../../services/provider_profile_service.dart';
import '../../widgets/loading_shimmer.dart';
import '../../widgets/empty_state.dart';
import '../home/request_card.dart';

class AvailableRequestsScreen extends ConsumerStatefulWidget {
  const AvailableRequestsScreen({super.key});

  @override
  ConsumerState<AvailableRequestsScreen> createState() =>
      _AvailableRequestsScreenState();
}

class _AvailableRequestsScreenState
    extends ConsumerState<AvailableRequestsScreen> {
  List<ServiceCategory> _categories = [];
  int? _selectedCategoryId;
  String _sortOption = 'newest';

  @override
  void initState() {
    super.initState();
    _loadCategories();
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadRequests());
  }

  Future<void> _loadCategories() async {
    try {
      final service = ref.read(providerProfileServiceProvider);
      final categories = await service.getCategories();
      setState(() => _categories = categories);
    } catch (_) {}
  }

  void _loadRequests() {
    ref.read(serviceRequestProvider.notifier).fetchAvailable(
          categoryId: _selectedCategoryId,
          sort: _sortOption,
        );
  }

  @override
  Widget build(BuildContext context) {
    final requestsState = ref.watch(serviceRequestProvider);

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        title: const Text('Available Requests'),
        actions: [
          PopupMenuButton<String>(
            icon: const Icon(Icons.sort),
            onSelected: (value) {
              setState(() => _sortOption = value);
              _loadRequests();
            },
            itemBuilder: (context) => [
              const PopupMenuItem(value: 'newest', child: Text('Newest First')),
              const PopupMenuItem(value: 'amount_high', child: Text('Highest Amount')),
              const PopupMenuItem(value: 'amount_low', child: Text('Lowest Amount')),
              const PopupMenuItem(value: 'date_soon', child: Text('Earliest Date')),
            ],
          ),
        ],
      ),
      body: Column(
        children: [
          _buildCategoryFilter(),
          Expanded(child: _buildRequestsList(requestsState)),
        ],
      ),
    );
  }

  Widget _buildCategoryFilter() {
    return SizedBox(
      height: 50,
      child: ListView(
        scrollDirection: Axis.horizontal,
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
        children: [
          _buildFilterChip('All', null),
          ..._categories.map((cat) => _buildFilterChip(cat.name, cat.id)),
        ],
      ),
    );
  }

  Widget _buildFilterChip(String label, int? categoryId) {
    final isSelected = _selectedCategoryId == categoryId;
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: FilterChip(
        label: Text(
          label,
          style: GoogleFonts.poppins(
            fontSize: 12,
            fontWeight: FontWeight.w500,
            color: isSelected ? Colors.white : AppColors.textPrimary,
          ),
        ),
        selected: isSelected,
        onSelected: (_) {
          setState(() => _selectedCategoryId = categoryId);
          _loadRequests();
        },
        selectedColor: AppColors.primary,
        backgroundColor: AppColors.surface,
        checkmarkColor: Colors.white,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(20),
        ),
      ),
    );
  }

  Widget _buildRequestsList(RequestsState state) {
    if (state.status == RequestsStatus.loading) {
      return const LoadingShimmer(height: 140, count: 5);
    }

    if (state.error != null) {
      return Center(
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            const Icon(Icons.error_outline, size: 48, color: AppColors.error),
            const SizedBox(height: 16),
            Text(
              'Failed to load requests',
              style: GoogleFonts.poppins(
                fontSize: 16,
                fontWeight: FontWeight.w600,
              ),
            ),
            const SizedBox(height: 8),
            Text(
              state.error!,
              textAlign: TextAlign.center,
              style: GoogleFonts.poppins(
                fontSize: 13,
                color: AppColors.textSecondary,
              ),
            ),
            const SizedBox(height: 16),
            ElevatedButton(
              onPressed: _loadRequests,
              child: const Text('Retry'),
            ),
          ],
        ),
      );
    }

    if (state.availableRequests.isEmpty) {
      return const EmptyState(
        icon: Icons.inbox_outlined,
        title: 'No available requests',
        subtitle: 'Check back later for new service requests',
      );
    }

    return RefreshIndicator(
      onRefresh: () async => _loadRequests(),
      child: ListView.separated(
        padding: const EdgeInsets.all(16),
        itemCount: state.availableRequests.length,
        separatorBuilder: (_, __) => const SizedBox(height: 10),
        itemBuilder: (context, index) {
          final request = state.availableRequests[index];
          return RequestCard(
            request: request,
            onTap: () =>
                context.push('/service-request/${request.id}'),
            onAccept: () async {
              try {
                await ref
                    .read(serviceRequestProvider.notifier)
                    .accept(request.id.toString());
                if (mounted) {
                  ScaffoldMessenger.of(context).showSnackBar(
                    const SnackBar(
                      content: Text('Request accepted!'),
                      backgroundColor: AppColors.success,
                    ),
                  );
                }
              } catch (e) {
                if (mounted) {
                  ScaffoldMessenger.of(context).showSnackBar(
                    SnackBar(
                      content: Text(
                        'Could not accept request: $e',
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                      ),
                      backgroundColor: AppColors.error,
                    ),
                  );
                }
              }
            },
          );
        },
      ),
    );
  }
}
