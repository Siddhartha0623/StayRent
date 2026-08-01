import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:cached_network_image/cached_network_image.dart';
import '../../config/theme.dart';
import '../../models/property.dart';
import '../../providers/property_provider.dart';
import '../../widgets/loading_shimmer.dart';
import '../../widgets/empty_state.dart';
import '../../widgets/custom_button.dart';

class PropertyDetailScreen extends ConsumerStatefulWidget {
  final String id;
  const PropertyDetailScreen({super.key, required this.id});

  @override
  ConsumerState<PropertyDetailScreen> createState() => _PropertyDetailScreenState();
}

class _PropertyDetailScreenState extends ConsumerState<PropertyDetailScreen> {
  Property? _property;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _loadProperty();
  }

  Future<void> _loadProperty() async {
    final property = await ref.read(propertyProvider.notifier).getPropertyById(widget.id);
    setState(() {
      _property = property;
      _loading = false;
    });
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return Scaffold(appBar: AppBar(), body: const LoadingShimmer());
    }
    if (_property == null) {
      return Scaffold(
        appBar: AppBar(),
        body: const EmptyState(icon: Icons.error_outline, title: 'Property not found'),
      );
    }
    final p = _property!;
    return Scaffold(
      body: CustomScrollView(
        slivers: [
          SliverAppBar(
            expandedHeight: 250,
            pinned: true,
            flexibleSpace: FlexibleSpaceBar(
              title: Text(p.title, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
              background: p.images.isNotEmpty
                  ? PageView.builder(
                      itemCount: p.images.length,
                      itemBuilder: (context, i) => CachedNetworkImage(
                        imageUrl: p.images[i].fullUrl,
                        fit: BoxFit.cover,
                        placeholder: (_, __) => Container(color: AppColors.lightGrey),
                        errorWidget: (_, __, ___) => Container(
                          color: AppColors.lightGrey,
                          child: const Icon(Icons.image, size: 48, color: AppColors.grey),
                        ),
                      ),
                    )
                  : Container(
                      color: AppColors.lightGrey,
                      child: const Icon(Icons.home, size: 80, color: AppColors.grey),
                    ),
            ),
            actions: [
              PopupMenuButton(
                itemBuilder: (context) => [
                  const PopupMenuItem(value: 'edit', child: Text('Edit Property')),
                  PopupMenuItem(
                    value: 'toggle',
                    child: Text(p.isAvailable ? 'Mark Unavailable' : 'Mark Available'),
                  ),
                  const PopupMenuItem(value: 'delete', child: Text('Delete', style: TextStyle(color: AppColors.error))),
                ],
                onSelected: (value) async {
                  if (value == 'edit') context.push('/edit-property/${p.id}');
                  if (value == 'delete') _showDeleteDialog();
                  if (value == 'toggle') _toggleAvailability();
                },
              ),
            ],
          ),
          SliverPadding(
            padding: const EdgeInsets.all(16),
            sliver: SliverList(
              delegate: SliverChildListDelegate([
                Row(
                  children: [
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                      decoration: BoxDecoration(
                        color: AppColors.primary.withOpacity(0.1),
                        borderRadius: BorderRadius.circular(8),
                      ),
                      child: Text(p.roomType, style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.w600, fontSize: 12)),
                    ),
                    const SizedBox(width: 8),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                      decoration: BoxDecoration(
                        color: p.isAvailable ? AppColors.secondary.withOpacity(0.1) : AppColors.error.withOpacity(0.1),
                        borderRadius: BorderRadius.circular(8),
                      ),
                      child: Text(
                        p.isAvailable ? 'Available' : 'Unavailable',
                        style: TextStyle(
                          color: p.isAvailable ? AppColors.secondary : AppColors.error,
                          fontWeight: FontWeight.w600, fontSize: 12,
                        ),
                      ),
                    ),
                    const Spacer(),
                    if (p.averageRating > 0) ...[
                      const Icon(Icons.star, color: AppColors.accent, size: 18),
                      const SizedBox(width: 4),
                      Text('${p.averageRating}', style: const TextStyle(fontWeight: FontWeight.w600)),
                    ],
                  ],
                ),
                const SizedBox(height: 16),
                Text('₹${p.rentAmount.toStringAsFixed(0)}/month',
                  style: const TextStyle(fontSize: 28, fontWeight: FontWeight.bold, color: AppColors.primary)),
                const SizedBox(height: 4),
                Text('Deposit: ₹${p.depositAmount.toStringAsFixed(0)}',
                  style: TextStyle(fontSize: 14, color: AppColors.grey)),
                const SizedBox(height: 16),
                Row(
                  children: [
                    const Icon(Icons.location_on, color: AppColors.error, size: 18),
                    const SizedBox(width: 4),
                    Expanded(child: Text('${p.address}, ${p.city}, ${p.state}',
                      style: TextStyle(color: AppColors.grey, fontSize: 14))),
                  ],
                ),
                const SizedBox(height: 20),
                _buildSection('Description', p.description),
                const SizedBox(height: 20),
                _buildSection('Details', ''),
                const SizedBox(height: 8),
                _buildDetailRow('Property Type', p.propertyType),
                _buildDetailRow('Room Type', p.roomType),
                _buildDetailRow('Rooms', '${p.totalRooms}'),
                _buildDetailRow('Bathrooms', '${p.totalBathrooms}'),
                if (p.floorNumber != null) _buildDetailRow('Floor', '${p.floorNumber}'),
                if (p.totalFloors != null) _buildDetailRow('Total Floors', '${p.totalFloors}'),
                _buildDetailRow('Furnishing', p.furnishingLabel),
                const SizedBox(height: 20),
                if (p.amenities.isNotEmpty) ...[
                  _buildSection('Amenities', ''),
                  const SizedBox(height: 8),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: p.amenities.map((a) => Chip(
                      label: Text(a, style: const TextStyle(fontSize: 12)),
                      backgroundColor: AppColors.lightGrey,
                      materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                    )).toList(),
                  ),
                  const SizedBox(height: 20),
                ],
                const SizedBox(height: 20),
                CustomButton(
                  text: p.isAvailable ? 'View Bookings' : 'Edit Property',
                  onPressed: () => p.isAvailable ? context.go('/bookings') : context.push('/edit-property/${p.id}'),
                ),
                const SizedBox(height: 40),
              ]),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildSection(String title, String content) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
        if (content.isNotEmpty) ...[
          const SizedBox(height: 8),
          Text(content, style: TextStyle(color: AppColors.grey, fontSize: 14, height: 1.5)),
        ],
      ],
    );
  }

  Widget _buildDetailRow(String label, String value) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: TextStyle(color: AppColors.grey, fontSize: 14)),
          Text(value, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
        ],
      ),
    );
  }

  void _showDeleteDialog() {
    showDialog(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Delete Property'),
        content: const Text('Are you sure you want to delete this property? This action cannot be undone.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          TextButton(
            onPressed: () async {
              Navigator.pop(context);
              final success = await ref.read(propertyProvider.notifier).deleteProperty(widget.id);
              if (success && mounted) {
                ScaffoldMessenger.of(context).showSnackBar(
                  const SnackBar(content: Text('Property deleted'), backgroundColor: AppColors.secondary));
                context.go('/home');
              }
            },
            child: const Text('Delete', style: TextStyle(color: AppColors.error)),
          ),
        ],
      ),
    );
  }

  void _toggleAvailability() async {
    final success = await ref.read(propertyProvider.notifier).updateProperty(
      widget.id, {'is_available': !(_property?.isAvailable ?? true)},
    );
    if (success) _loadProperty();
  }
}
