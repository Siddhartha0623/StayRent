import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../config/theme.dart';
import '../../providers/property_provider.dart';
import '../../widgets/property_card_owner.dart';
import '../../widgets/loading_shimmer.dart';
import '../../widgets/empty_state.dart';

class PropertyListScreen extends ConsumerStatefulWidget {
  const PropertyListScreen({super.key});

  @override
  ConsumerState<PropertyListScreen> createState() => _PropertyListScreenState();
}

class _PropertyListScreenState extends ConsumerState<PropertyListScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref.read(propertyProvider.notifier).fetchMyProperties(refresh: true);
    });
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(propertyProvider);

    return Scaffold(
      appBar: AppBar(
        title: const Text('My Properties'),
        actions: [
          IconButton(
            icon: const Icon(Icons.add),
            onPressed: () => context.push('/add-property'),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.read(propertyProvider.notifier).fetchMyProperties(refresh: true),
        child: state.loading && state.properties.isEmpty
            ? const LoadingShimmer()
            : state.properties.isEmpty
                ? const EmptyState(
                    icon: Icons.business_outlined,
                    title: 'No Properties Yet',
                    subtitle: 'Add your first property to start receiving bookings',
                  )
                : ListView.builder(
                    padding: const EdgeInsets.all(16),
                    itemCount: state.properties.length,
                    itemBuilder: (context, index) {
                      final property = state.properties[index];
                      final imageUrl = property.primaryImageUrl.isNotEmpty ? property.primaryImageUrl : null;
                      return PropertyCardOwner(
                        title: property.title,
                        type: property.propertyType,
                        roomType: property.roomType,
                        rent: property.rentAmount,
                        isAvailable: property.isAvailable,
                        imageUrl: imageUrl,
                        bookingCount: property.totalBookings,
                        onTap: () => context.push('/property/${property.id}'),
                        onEdit: () => context.push('/edit-property/${property.id}'),
                        onDelete: () => _confirmDelete(property.id, property.title),
                      );
                    },
                  ),
      ),
    );
  }

  void _confirmDelete(int id, String title) {
    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Delete Property'),
        content: Text('Delete "$title"? This cannot be undone.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          TextButton(
            onPressed: () async {
              Navigator.pop(ctx);
              final success = await ref.read(propertyProvider.notifier).deleteProperty(id.toString());
              if (mounted) {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(
                    content: Text(success ? 'Property deleted' : 'Failed to delete'),
                    backgroundColor: success ? AppColors.secondary : AppColors.error,
                  ),
                );
              }
            },
            child: const Text('Delete', style: TextStyle(color: AppColors.error)),
          ),
        ],
      ),
    );
  }
}
