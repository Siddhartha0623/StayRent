import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:google_fonts/google_fonts.dart';
import '../../config/theme.dart';
import '../../config/constants.dart';
import '../../providers/service_request_provider.dart';
import '../../widgets/loading_shimmer.dart';
import '../../widgets/empty_state.dart';
import '../home/request_card.dart';

class MyRequestsScreen extends ConsumerStatefulWidget {
  const MyRequestsScreen({super.key});

  @override
  ConsumerState<MyRequestsScreen> createState() => _MyRequestsScreenState();
}

class _MyRequestsScreenState extends ConsumerState<MyRequestsScreen>
    with SingleTickerProviderStateMixin {
  late TabController _tabController;

  final _tabs = [
    const Tab(text: 'Pending'),
    const Tab(text: 'Active'),
    const Tab(text: 'Completed'),
    const Tab(text: 'Cancelled'),
  ];

  final _tabStatuses = [
    StatusConstants.pending,
    StatusConstants.accepted,
    StatusConstants.completed,
    StatusConstants.cancelled,
  ];

  @override
  void initState() {
    super.initState();
    _tabController = TabController(length: _tabs.length, vsync: this);
    _tabController.addListener(_onTabChanged);
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadRequests(_tabStatuses[0]));
  }

  void _onTabChanged() {
    if (!_tabController.indexIsChanging) {
      _loadRequests(_tabStatuses[_tabController.index]);
    }
  }

  void _loadRequests(String status) {
    ref.read(serviceRequestProvider.notifier).fetchMy(status: status);
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final requestsState = ref.watch(serviceRequestProvider);

    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        title: Text(
          'My Requests',
          style: GoogleFonts.poppins(
            fontSize: 20,
            fontWeight: FontWeight.w600,
          ),
        ),
        bottom: TabBar(
          controller: _tabController,
          tabs: _tabs,
          labelColor: AppColors.primary,
          unselectedLabelColor: AppColors.textSecondary,
          indicatorColor: AppColors.primary,
          labelStyle: GoogleFonts.poppins(
            fontWeight: FontWeight.w600,
            fontSize: 13,
          ),
          unselectedLabelStyle: GoogleFonts.poppins(
            fontWeight: FontWeight.w500,
            fontSize: 13,
          ),
        ),
      ),
      body: TabBarView(
        controller: _tabController,
        children: _tabStatuses.map((status) {
          return _buildRequestList(requestsState, status);
        }).toList(),
      ),
    );
  }

  Widget _buildRequestList(RequestsState state, String status) {
    if (state.status == RequestsStatus.loading) {
      return const LoadingShimmer(height: 140, count: 5);
    }

    final filteredRequests = state.myRequests
        .where((r) =>
            r.status == status ||
            (status == StatusConstants.accepted &&
                r.status == StatusConstants.inProgress))
        .toList();

    if (filteredRequests.isEmpty) {
      return EmptyState(
        icon: _getEmptyIcon(status),
        title: _getEmptyTitle(status),
        subtitle: _getEmptySubtitle(status),
      );
    }

    return RefreshIndicator(
      onRefresh: () async => _loadRequests(status),
      child: ListView.separated(
        padding: const EdgeInsets.all(16),
        itemCount: filteredRequests.length,
        separatorBuilder: (_, __) => const SizedBox(height: 10),
        itemBuilder: (context, index) {
          final request = filteredRequests[index];
          return RequestCard(
            request: request,
            onTap: () =>
                context.push('/service-request/${request.id}'),
          );
        },
      ),
    );
  }

  IconData _getEmptyIcon(String status) {
    switch (status) {
      case StatusConstants.pending:
        return Icons.pending_actions_outlined;
      case StatusConstants.accepted:
        return Icons.work_outline;
      case StatusConstants.completed:
        return Icons.check_circle_outline;
      case StatusConstants.cancelled:
        return Icons.cancel_outlined;
      default:
        return Icons.inbox_outlined;
    }
  }

  String _getEmptyTitle(String status) {
    switch (status) {
      case StatusConstants.pending:
        return 'No pending requests';
      case StatusConstants.accepted:
        return 'No active jobs';
      case StatusConstants.completed:
        return 'No completed jobs';
      case StatusConstants.cancelled:
        return 'No cancelled jobs';
      default:
        return 'No requests';
    }
  }

  String _getEmptySubtitle(String status) {
    switch (status) {
      case StatusConstants.pending:
        return 'New incoming requests will appear here';
      case StatusConstants.accepted:
        return 'Your accepted jobs will appear here';
      case StatusConstants.completed:
        return 'Completed jobs will appear here';
      case StatusConstants.cancelled:
        return 'Cancelled jobs will appear here';
      default:
        return '';
    }
  }
}
