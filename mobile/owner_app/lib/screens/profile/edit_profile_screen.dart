import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import '../../config/theme.dart';
import '../../models/user.dart';
import '../../providers/auth_provider.dart';
import '../../services/profile_service.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/custom_text_field.dart';

class EditProfileScreen extends ConsumerStatefulWidget {
  const EditProfileScreen({super.key});

  @override
  ConsumerState<EditProfileScreen> createState() => _EditProfileScreenState();
}

class _EditProfileScreenState extends ConsumerState<EditProfileScreen> {
  late TextEditingController _nameController;
  late TextEditingController _phoneController;
  late TextEditingController _locationController;
  late String _initialName;
  late String _initialPhone;
  late String _initialLocation;
  bool _loading = false;
  bool _saved = false;
  bool _discardDialogOpen = false;
  File? _pickedImage;
  final _profileService = ProfileService();
  final _picker = ImagePicker();

  @override
  void initState() {
    super.initState();
    final user = ref.read(authProvider).user;
    _nameController = TextEditingController(text: user?.fullName ?? '');
    _phoneController = TextEditingController(text: user?.phone ?? '');
    _locationController = TextEditingController(text: user?.location ?? '');
    _initialName = _nameController.text.trim();
    _initialPhone = _phoneController.text.trim();
    _initialLocation = _locationController.text.trim();
    _nameController.addListener(_onFieldChanged);
    _phoneController.addListener(_onFieldChanged);
    _locationController.addListener(_onFieldChanged);
  }

  @override
  void dispose() {
    _nameController.dispose();
    _phoneController.dispose();
    _locationController.dispose();
    super.dispose();
  }

  bool get _isDirty {
    return _pickedImage != null ||
        _nameController.text.trim() != _initialName ||
        _phoneController.text.trim() != _initialPhone ||
        _locationController.text.trim() != _initialLocation;
  }

  bool get _canPop => _saved || (!_loading && !_isDirty);

  void _onFieldChanged() {
    if (mounted) setState(() {});
  }

  void _onPopInvoked(bool didPop, Object? result) {
    if (didPop) return;
    if (_loading || _saved) return;
    _confirmDiscard();
  }

  Future<void> _confirmDiscard() async {
    if (_discardDialogOpen || !mounted || _loading || _saved) return;
    setState(() => _discardDialogOpen = true);
    final discard = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Discard changes?'),
        content: const Text('Your unsaved changes will be lost.'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Keep Editing'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Discard', style: TextStyle(color: AppColors.error)),
          ),
        ],
      ),
    );
    if (!mounted) return;
    setState(() => _discardDialogOpen = false);
    if (discard == true) {
      context.pop();
    }
  }

  Future<void> _pickImage() async {
    final image = await _picker.pickImage(source: ImageSource.gallery, imageQuality: 80);
    if (image != null) {
      setState(() => _pickedImage = File(image.path));
    }
  }

  Future<void> _save() async {
    if (_loading) return;
    setState(() => _loading = true);
    Map<String, dynamic>? result;
    try {
      result = await _profileService.updateProfile(
        fullName: _nameController.text.trim(),
        phone: _phoneController.text.trim(),
      );

      if (_pickedImage != null) {
        await _profileService.uploadPhoto(_pickedImage!);
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _loading = false;
          _discardDialogOpen = false;
        });
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Update failed: $e'), backgroundColor: AppColors.error));
      }
      return;
    }

    if (!mounted) return;

    final userJson = result['user'];
    if (userJson != null) {
      ref.read(authProvider.notifier).updateUser(User.fromJson(userJson));
    } else {
      final current = ref.read(authProvider).user;
      if (current != null) {
        ref.read(authProvider.notifier).updateUser(current.copyWith(
          fullName: _nameController.text.trim(),
          phone: _phoneController.text.trim(),
        ));
      }
    }

    setState(() {
      _loading = false;
      _saved = true;
      _discardDialogOpen = false;
    });
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(content: Text('Profile updated'), backgroundColor: AppColors.secondary));
    context.pop();
  }

  @override
  Widget build(BuildContext context) {
    final user = ref.watch(authProvider).user;
    return PopScope(
      canPop: _canPop,
      onPopInvokedWithResult: _onPopInvoked,
      child: Scaffold(
      appBar: AppBar(title: const Text('Edit Profile')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(20),
        child: Column(
          children: [
            GestureDetector(
              onTap: _pickImage,
              child: Stack(
                children: [
                  CircleAvatar(
                    radius: 50,
                    backgroundColor: AppColors.primary.withValues(alpha: 0.1),
                    backgroundImage: _pickedImage != null ? FileImage(_pickedImage!) : null,
                    child: _pickedImage == null
                        ? Text(
                            user?.initials ?? 'O',
                            style: const TextStyle(fontSize: 32, fontWeight: FontWeight.bold, color: AppColors.primary),
                          )
                        : null,
                  ),
                  Positioned(
                    bottom: 0,
                    right: 0,
                    child: Container(
                      padding: const EdgeInsets.all(8),
                      decoration: const BoxDecoration(
                        color: AppColors.primary,
                        shape: BoxShape.circle,
                      ),
                      child: const Icon(Icons.camera_alt, size: 18, color: Colors.white),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 32),
            CustomTextField(controller: _nameController, label: 'Full Name', prefixIcon: Icons.person_outline),
            const SizedBox(height: 16),
            CustomTextField(
              controller: _phoneController,
              label: 'Phone Number',
              keyboardType: TextInputType.phone,
              prefixIcon: Icons.phone_outlined,
            ),
            const SizedBox(height: 16),
            CustomTextField(controller: _locationController, label: 'Location', prefixIcon: Icons.location_on_outlined),
            const SizedBox(height: 32),
            CustomButton(text: 'Save Changes', isLoading: _loading, onPressed: _save),
          ],
        ),
      ),
      ),
    );
  }
}
