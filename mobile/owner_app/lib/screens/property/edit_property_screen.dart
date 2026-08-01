import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../config/theme.dart';
import '../../providers/property_provider.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/custom_text_field.dart';
import '../../widgets/loading_shimmer.dart';

class EditPropertyScreen extends ConsumerStatefulWidget {
  final String id;
  const EditPropertyScreen({super.key, required this.id});

  @override
  ConsumerState<EditPropertyScreen> createState() => _EditPropertyScreenState();
}

class _EditPropertyScreenState extends ConsumerState<EditPropertyScreen> {
  bool _loading = true;
  bool _saving = false;

  late TextEditingController _titleController;
  late TextEditingController _descriptionController;
  late TextEditingController _addressController;
  late TextEditingController _cityController;
  late TextEditingController _stateController;
  late TextEditingController _rentController;
  late TextEditingController _depositController;
  late TextEditingController _roomsController;
  late TextEditingController _bathroomsController;
  String _furnishing = 'unfurnished';

  @override
  void initState() {
    super.initState();
    _titleController = TextEditingController();
    _descriptionController = TextEditingController();
    _addressController = TextEditingController();
    _cityController = TextEditingController();
    _stateController = TextEditingController();
    _rentController = TextEditingController();
    _depositController = TextEditingController();
    _roomsController = TextEditingController();
    _bathroomsController = TextEditingController();
    _loadProperty();
  }

  Future<void> _loadProperty() async {
    final property = await ref.read(propertyProvider.notifier).getPropertyById(widget.id);
    if (property != null) {
      setState(() {
        _titleController.text = property.title;
        _descriptionController.text = property.description;
        _addressController.text = property.address;
        _cityController.text = property.city;
        _stateController.text = property.state;
        _rentController.text = property.rentAmount.toStringAsFixed(0);
        _depositController.text = property.depositAmount.toStringAsFixed(0);
        _roomsController.text = '${property.totalRooms}';
        _bathroomsController.text = '${property.totalBathrooms}';
        _furnishing = property.furnishingStatus;
        _loading = false;
      });
    } else {
      setState(() => _loading = false);
    }
  }

  Future<void> _save() async {
    setState(() => _saving = true);
    final data = {
      'title': _titleController.text.trim(),
      'description': _descriptionController.text.trim(),
      'address': _addressController.text.trim(),
      'city': _cityController.text.trim(),
      'state': _stateController.text.trim(),
      'rent_amount': double.tryParse(_rentController.text) ?? 0,
      'deposit_amount': double.tryParse(_depositController.text) ?? 0,
      'total_rooms': int.tryParse(_roomsController.text) ?? 1,
      'total_bathrooms': int.tryParse(_bathroomsController.text) ?? 1,
      'furnishing_status': _furnishing,
    };
    final success = await ref.read(propertyProvider.notifier).updateProperty(widget.id, data);
    setState(() => _saving = false);
    if (success && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Property updated'), backgroundColor: AppColors.secondary));
      context.pop();
    } else if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Update failed'), backgroundColor: AppColors.error));
    }
  }

  @override
  void dispose() {
    _titleController.dispose();
    _descriptionController.dispose();
    _addressController.dispose();
    _cityController.dispose();
    _stateController.dispose();
    _rentController.dispose();
    _depositController.dispose();
    _roomsController.dispose();
    _bathroomsController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) return Scaffold(appBar: AppBar(), body: const LoadingShimmer());
    return Scaffold(
      appBar: AppBar(title: const Text('Edit Property')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            CustomTextField(controller: _titleController, label: 'Title *', prefixIcon: Icons.title),
            const SizedBox(height: 16),
            CustomTextField(controller: _descriptionController, label: 'Description', maxLines: 3),
            const SizedBox(height: 16),
            CustomTextField(controller: _addressController, label: 'Address *', prefixIcon: Icons.location_on_outlined),
            const SizedBox(height: 16),
            Row(
              children: [
                Expanded(child: CustomTextField(controller: _cityController, label: 'City')),
                const SizedBox(width: 12),
                Expanded(child: CustomTextField(controller: _stateController, label: 'State')),
              ],
            ),
            const SizedBox(height: 16),
            Row(
              children: [
                Expanded(child: CustomTextField(controller: _rentController, label: 'Rent (₹) *', keyboardType: TextInputType.number)),
                const SizedBox(width: 12),
                Expanded(child: CustomTextField(controller: _depositController, label: 'Deposit (₹)', keyboardType: TextInputType.number)),
              ],
            ),
            const SizedBox(height: 16),
            Row(
              children: [
                Expanded(child: CustomTextField(controller: _roomsController, label: 'Rooms', keyboardType: TextInputType.number)),
                const SizedBox(width: 12),
                Expanded(child: CustomTextField(controller: _bathroomsController, label: 'Bathrooms', keyboardType: TextInputType.number)),
              ],
            ),
            const SizedBox(height: 16),
            DropdownButtonFormField<String>(
              value: _furnishing,
              decoration: const InputDecoration(labelText: 'Furnishing'),
              items: ['unfurnished', 'semi_furnished', 'fully_furnished'].map((f) => DropdownMenuItem(
                value: f,
                child: Text(f.replaceAll('_', ' ').split(' ').map((w) => w[0].toUpperCase() + w.substring(1)).join(' ')),
              )).toList(),
              onChanged: (v) => setState(() => _furnishing = v!),
            ),
            const SizedBox(height: 32),
            CustomButton(text: 'Save Changes', isLoading: _saving, onPressed: _save),
          ],
        ),
      ),
    );
  }
}
