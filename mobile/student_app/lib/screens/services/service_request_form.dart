import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';
import '../../config/theme.dart';
import '../../models/service_provider.dart';
import '../../providers/service_provider.dart';
import '../../providers/location_provider.dart';
import '../../widgets/custom_button.dart';

class ServiceRequestForm extends ConsumerStatefulWidget {
  final ServiceProviderModel provider;
  final VoidCallback onRequestCreated;

  const ServiceRequestForm({
    super.key,
    required this.provider,
    required this.onRequestCreated,
  });

  @override
  ConsumerState<ServiceRequestForm> createState() => _ServiceRequestFormState();
}

class _ServiceRequestFormState extends ConsumerState<ServiceRequestForm> {
  final _formKey = GlobalKey<FormState>();
  final _descriptionController = TextEditingController();
  final _notesController = TextEditingController();
  final _descriptionFocus = FocusNode();
  final _notesFocus = FocusNode();
  bool _dismissedKeyboardByBack = false;
  DateTime? _serviceDate;
  String? _serviceTime;
  bool _isSubmitting = false;

  @override
  void dispose() {
    _descriptionController.dispose();
    _notesController.dispose();
    _descriptionFocus.dispose();
    _notesFocus.dispose();
    super.dispose();
  }

  Future<void> _selectDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: DateTime.now().add(const Duration(days: 1)),
      firstDate: DateTime.now(),
      lastDate: DateTime.now().add(const Duration(days: 90)),
      builder: (context, child) {
        return Theme(
          data: Theme.of(context).copyWith(
            colorScheme: const ColorScheme.light(primary: AppColors.primary),
          ),
          child: child!,
        );
      },
    );
    if (picked != null) setState(() => _serviceDate = picked);
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    if (_serviceDate == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Please select a date'),
          backgroundColor: AppColors.warning,
        ),
      );
      return;
    }

    setState(() => _isSubmitting = true);

    final location = ref.read(locationProvider);
    final address = (location.currentAddress?.isNotEmpty ?? false)
        ? location.currentAddress!
        : '${widget.provider.area}, ${widget.provider.city}';

    final success =
        await ref.read(serviceProvider.notifier).createServiceRequest(
              providerId: widget.provider.id,
              categoryId: widget.provider.categoryId,
              title: _descriptionController.text.trim(),
              description: _descriptionController.text.trim(),
              address: address,
              serviceDate: _serviceDate!,
              serviceTime: _serviceTime,
            );

    setState(() => _isSubmitting = false);

    if (success && mounted) widget.onRequestCreated();
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (didPop) return;
        final keyboardOpen = MediaQuery.of(context).viewInsets.bottom > 0;
        if (_dismissedKeyboardByBack && !keyboardOpen) {
          _dismissedKeyboardByBack = false;
          Navigator.of(context).pop();
        } else if (keyboardOpen) {
          FocusManager.instance.primaryFocus?.unfocus();
          _dismissedKeyboardByBack = true;
        } else {
          Navigator.of(context).pop();
        }
      },
      child: Padding(
        padding: EdgeInsets.only(
          bottom: MediaQuery.of(context).viewInsets.bottom,
        ),
        child: Container(
          padding: const EdgeInsets.all(24),
          child: Form(
            key: _formKey,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Center(
                  child: Container(
                    width: 40,
                    height: 4,
                    decoration: BoxDecoration(
                      color: AppColors.borderLight,
                      borderRadius: BorderRadius.circular(2),
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                Text(
                  'Request Service from ${widget.provider.businessName}',
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                const SizedBox(height: 20),
                TextFormField(
                  controller: _descriptionController,
                  focusNode: _descriptionFocus,
                  maxLines: 3,
                  decoration: const InputDecoration(
                    labelText: 'Describe your issue',
                    hintText: 'What do you need help with?',
                    alignLabelWithHint: true,
                  ),
                  validator: (v) {
                    if (v == null || v.trim().isEmpty)
                      return 'Description is required';
                    return null;
                  },
                ),
                const SizedBox(height: 16),
                GestureDetector(
                  onTap: _selectDate,
                  child: AbsorbPointer(
                    child: TextFormField(
                      decoration: const InputDecoration(
                        labelText: 'Preferred Date',
                        prefixIcon: Icon(Icons.calendar_today),
                      ),
                      controller: TextEditingController(
                        text: _serviceDate != null
                            ? DateFormat('dd MMM yyyy').format(_serviceDate!)
                            : '',
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                DropdownButtonFormField<String>(
                  decoration: const InputDecoration(
                    labelText: 'Preferred Time (optional)',
                    prefixIcon: Icon(Icons.access_time),
                  ),
                  items: const [
                    DropdownMenuItem(
                        value: '09:00:00',
                        child: Text('Morning (9 AM - 12 PM)')),
                    DropdownMenuItem(
                        value: '12:00:00',
                        child: Text('Afternoon (12 PM - 4 PM)')),
                    DropdownMenuItem(
                        value: '16:00:00',
                        child: Text('Evening (4 PM - 7 PM)')),
                  ],
                  onChanged: (v) => setState(() => _serviceTime = v),
                ),
                const SizedBox(height: 16),
                TextFormField(
                  controller: _notesController,
                  focusNode: _notesFocus,
                  maxLines: 2,
                  decoration: const InputDecoration(
                    labelText: 'Additional Notes (optional)',
                    hintText: 'Any specific instructions...',
                    alignLabelWithHint: true,
                  ),
                ),
                const SizedBox(height: 24),
                SizedBox(
                  width: double.infinity,
                  child: CustomButton(
                    text: 'Submit Request',
                    isLoading: _isSubmitting,
                    onPressed: _submit,
                  ),
                ),
                const SizedBox(height: 8),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
