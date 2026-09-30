import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:cached_network_image/cached_network_image.dart';
import '../../config/theme.dart';
import '../../models/property.dart';
import '../../providers/property_provider.dart';
import '../../services/api_service.dart';
import '../../services/property_service.dart';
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

  Future<void> _openEdit() async {
    await context.push('/edit-property/${widget.id}');
    if (mounted) _loadProperty();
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
                  if (value == 'edit') _openEdit();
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
                        color: AppColors.primary.withValues(alpha: 0.1),
                        borderRadius: BorderRadius.circular(8),
                      ),
                      child: Text(p.roomType, style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.w600, fontSize: 12)),
                    ),
                    const SizedBox(width: 8),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                      decoration: BoxDecoration(
                        color: p.isAvailable ? AppColors.secondary.withValues(alpha: 0.1) : AppColors.error.withValues(alpha: 0.1),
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
                _buildSection('Rent Reminders', ''),
                const SizedBox(height: 8),
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: Text(
                    'Remind tenants before their monthly rent is due and control the grace period before late fees apply.',
                    style: TextStyle(fontSize: 13, color: AppColors.grey, height: 1.4),
                  ),
                ),
                OutlinedButton.icon(
                  onPressed: _showReminderSheet,
                  icon: const Icon(Icons.notifications_active_outlined),
                  label: const Text('Reminder Settings'),
                  style: OutlinedButton.styleFrom(foregroundColor: AppColors.primary),
                ),
                const SizedBox(height: 20),
                CustomButton(
                  text: p.isAvailable ? 'View Bookings' : 'Edit Property',
                  onPressed: () => p.isAvailable ? context.go('/bookings') : _openEdit(),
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
                context.go('/properties');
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

  Future<void> _showReminderSheet() async {
    final propertyId = int.tryParse(widget.id);
    if (propertyId == null) return;
    final result = await showModalBottomSheet<ReminderConfig>(
      context: context,
      isScrollControlled: true,
      builder: (context) => _ReminderSettingsSheet(propertyId: propertyId),
    );
    if (result == null || !mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(
        content: Text('Reminder settings saved.'),
        backgroundColor: AppColors.success,
      ),
    );
  }
}

class _ReminderSettingsSheet extends StatefulWidget {
  final int propertyId;
  const _ReminderSettingsSheet({required this.propertyId});

  @override
  State<_ReminderSettingsSheet> createState() => _ReminderSettingsSheetState();
}

class _ReminderSettingsSheetState extends State<_ReminderSettingsSheet> {
  final _service = PropertyService();
  final TextEditingController _daysBefore = TextEditingController();
  final TextEditingController _graceDays = TextEditingController();

  bool _enabled = true;
  bool _loading = true;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _daysBefore.dispose();
    _graceDays.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final config = await _service.getReminderConfig(widget.propertyId);
      if (!mounted) return;
      setState(() {
        _enabled = config.enabled;
        _daysBefore.text = '${config.reminderDaysBefore}';
        _graceDays.text = '${config.graceDays}';
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.toString();
        _loading = false;
      });
    }
  }

  Future<void> _save() async {
    final daysBefore = int.tryParse(_daysBefore.text.trim());
    final graceDays = int.tryParse(_graceDays.text.trim());
    if (daysBefore == null || daysBefore < 0 || daysBefore > 30) {
      _showError('Remind days before must be between 0 and 30.');
      return;
    }
    if (graceDays == null || graceDays < 0 || graceDays > 60) {
      _showError('Grace days must be between 0 and 60.');
      return;
    }
    setState(() => _saving = true);
    try {
      await _service.saveReminderConfig(
        widget.propertyId,
        reminderDaysBefore: daysBefore,
        graceDays: graceDays,
        enabled: _enabled,
      );
      if (!mounted) return;
      Navigator.of(context).pop(true);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _saving = false);
      _showError(e.message);
    } catch (e) {
      if (!mounted) return;
      setState(() => _saving = false);
      _showError(e.toString());
    }
  }

  void _showError(String message) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(message), backgroundColor: AppColors.error),
    );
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
          const Text('Rent Reminder Settings',
              style: TextStyle(fontSize: 17, fontWeight: FontWeight.w600)),
          const SizedBox(height: 8),
          Text(
            'Owners use these settings to control reminder and late-fee behavior for monthly rent on this property.',
            style: TextStyle(fontSize: 13, color: AppColors.grey, height: 1.4),
          ),
          const SizedBox(height: 20),
          if (_loading) ...[
            const Center(child: CircularProgressIndicator()),
            const SizedBox(height: 24),
          ] else if (_error != null) ...[
            Row(
              children: [
                const Icon(Icons.error_outline, color: AppColors.error, size: 20),
                const SizedBox(width: 8),
                Expanded(child: Text(_error!, style: const TextStyle(color: AppColors.error, fontSize: 13))),
              ],
            ),
            const SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              child: OutlinedButton.icon(
                onPressed: () {
                  setState(() {
                    _loading = true;
                    _error = null;
                  });
                  _load();
                },
                icon: const Icon(Icons.refresh),
                label: const Text('Retry'),
              ),
            ),
            const SizedBox(height: 24),
          ] else ...[
            SwitchListTile(
              contentPadding: EdgeInsets.zero,
              title: const Text('Enable reminders', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w500)),
              subtitle: Text(
                'Notify tenants before rent is due',
                style: TextStyle(fontSize: 12, color: AppColors.grey),
              ),
              activeTrackColor: AppColors.primary,
              value: _enabled,
              onChanged: (v) => setState(() => _enabled = v),
            ),
            const SizedBox(height: 8),
            TextField(
              controller: _daysBefore,
              keyboardType: const TextInputType.numberWithOptions(signed: false),
              decoration: const InputDecoration(
                labelText: 'Remind days before due date (0–30)',
              ),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _graceDays,
              keyboardType: const TextInputType.numberWithOptions(signed: false),
              decoration: const InputDecoration(
                labelText: 'Grace days (0–60)',
              ),
            ),
            const SizedBox(height: 4),
            Text(
              'No reminder was sent yet. The cron job reads these values to schedule reminders and apply late fees.',
              style: TextStyle(fontSize: 12, color: AppColors.grey),
            ),
            const SizedBox(height: 20),
            SizedBox(
              width: double.infinity,
              child: ElevatedButton(
                onPressed: _saving ? null : _save,
                child: _saving
                    ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                    : const Text('Save Settings'),
              ),
            ),
            const SizedBox(height: 24),
          ],
        ],
      ),
    );
  }
}
