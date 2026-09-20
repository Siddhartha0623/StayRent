import 'dart:convert';
import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';
import '../../config/theme.dart';
import '../../providers/verification_provider.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/loading_shimmer.dart';

class VerificationScreen extends ConsumerStatefulWidget {
  const VerificationScreen({super.key});

  @override
  ConsumerState<VerificationScreen> createState() => _VerificationScreenState();
}

class _VerificationScreenState extends ConsumerState<VerificationScreen> {
  String _idType = 'Aadhaar Card';
  final _idNumberController = TextEditingController();
  bool _loading = false;
  File? _governmentIdFile;
  File? _ownershipProofFile;
  File? _policeVerificationFile;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref.read(verificationProvider.notifier).checkStatus();
    });
  }

  @override
  void dispose() {
    _idNumberController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_idNumberController.text.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Please enter your ID number'), backgroundColor: AppColors.error));
      return;
    }
    setState(() => _loading = true);
    final data = <String, dynamic>{
      'government_id_type': _idType,
      'government_id_number': _idNumberController.text.trim(),
    };
    if (_governmentIdFile != null) {
      final bytes = _governmentIdFile!.readAsBytesSync();
      if (bytes.length > 5 * 1024 * 1024) {
        setState(() => _loading = false);
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(content: Text('Government ID file must be under 5 MB'), backgroundColor: AppColors.error));
        }
        return;
      }
      data['government_id_doc'] = base64Encode(bytes);
    }
    if (_ownershipProofFile != null) {
      final bytes = _ownershipProofFile!.readAsBytesSync();
      if (bytes.length > 5 * 1024 * 1024) {
        setState(() => _loading = false);
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(content: Text('Ownership proof file must be under 5 MB'), backgroundColor: AppColors.error));
        }
        return;
      }
      data['ownership_proof_doc'] = base64Encode(bytes);
    }
    if (_policeVerificationFile != null) {
      final bytes = _policeVerificationFile!.readAsBytesSync();
      if (bytes.length > 5 * 1024 * 1024) {
        setState(() => _loading = false);
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(content: Text('Police verification file must be under 5 MB'), backgroundColor: AppColors.error));
        }
        return;
      }
      data['police_verification_doc'] = base64Encode(bytes);
    }
    final success = await ref.read(verificationProvider.notifier).submitVerification(data);
    setState(() => _loading = false);
    if (success && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Verification submitted!'), backgroundColor: AppColors.secondary));
    }
  }

  @override
  Widget build(BuildContext context) {
    final vState = ref.watch(verificationProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('Verification')),
      body: vState.loading && vState.verification == null
          ? const LoadingShimmer()
          : SingleChildScrollView(
              padding: const EdgeInsets.all(20),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (vState.verification != null) ...[
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(20),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                Icon(
                                  vState.verification!.isVerified ? Icons.verified : Icons.pending,
                                  color: vState.verification!.isVerified ? AppColors.secondary : AppColors.warning,
                                  size: 28,
                                ),
                                const SizedBox(width: 12),
                                Text(
                                  'Verification: ${vState.verification!.statusLabel}',
                                  style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
                                ),
                              ],
                            ),
                            const SizedBox(height: 16),
                            if (vState.verification!.governmentIdType != null)
                              _infoRow('ID Type', vState.verification!.governmentIdType!),
                            if (vState.verification!.governmentIdNumber != null)
                              _infoRow('ID Number', vState.verification!.governmentIdNumber!),
                            _infoRow('Police Verification', vState.verification!.statusLabel),
                          ],
                        ),
                      ),
                    ),
                    const SizedBox(height: 24),
                  ],
                  const Text('Submit Verification', style: TextStyle(fontSize: 20, fontWeight: FontWeight.bold)),
                  const SizedBox(height: 8),
                  Text('Complete verification to build trust with tenants', style: TextStyle(color: AppColors.grey)),
                  const SizedBox(height: 24),
                  DropdownButtonFormField<String>(
                    value: _idType,
                    decoration: const InputDecoration(labelText: 'Government ID Type'),
                    items: ['Aadhaar Card', 'PAN Card', 'Voter ID', 'Passport', 'Driving License']
                        .map((t) => DropdownMenuItem(value: t, child: Text(t)))
                        .toList(),
                    onChanged: (v) => setState(() => _idType = v!),
                  ),
                  const SizedBox(height: 16),
                  TextField(
                    controller: _idNumberController,
                    decoration: const InputDecoration(
                      labelText: 'ID Number',
                      hintText: 'Enter your ID number',
                    ),
                  ),
                  const SizedBox(height: 16),
                  _uploadButton('Upload Government ID', Icons.credit_card, _governmentIdFile, (f) {
                    setState(() => _governmentIdFile = f);
                  }),
                  const SizedBox(height: 12),
                  _uploadButton('Upload Ownership Proof', Icons.home_outlined, _ownershipProofFile, (f) {
                    setState(() => _ownershipProofFile = f);
                  }),
                  const SizedBox(height: 12),
                  _uploadButton('Upload Police Verification', Icons.shield_outlined, _policeVerificationFile, (f) {
                    setState(() => _policeVerificationFile = f);
                  }),
                  const SizedBox(height: 24),
                  CustomButton(text: 'Submit for Verification', isLoading: _loading, onPressed: _submit),
                ],
              ),
            ),
    );
  }

  Widget _infoRow(String label, String value) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: TextStyle(color: AppColors.grey)),
          Text(value, style: const TextStyle(fontWeight: FontWeight.w600)),
        ],
      ),
    );
  }

  Widget _uploadButton(String label, IconData icon, File? file, ValueChanged<File> onPicked) {
    final fileName = file?.path.split(Platform.pathSeparator).last;
    return OutlinedButton.icon(
      onPressed: () async {
        final picker = ImagePicker();
        final picked = await picker.pickImage(source: ImageSource.gallery, imageQuality: 80);
        if (picked != null) {
          onPicked(File(picked.path));
        }
      },
      icon: Icon(file != null ? Icons.check_circle_outline : icon),
      label: Text(file != null ? '$label ($fileName)' : label),
      style: OutlinedButton.styleFrom(
        minimumSize: const Size(double.infinity, 48),
        alignment: Alignment.centerLeft,
        foregroundColor: file != null ? AppColors.secondary : null,
      ),
    );
  }
}
