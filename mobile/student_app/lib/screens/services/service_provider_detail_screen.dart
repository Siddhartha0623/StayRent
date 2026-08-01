import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_rating_bar/flutter_rating_bar.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../config/theme.dart';
import '../../services/service_service.dart';
import '../../models/service_provider.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/avatar_widget.dart';
import '../../widgets/error_widget.dart';
import 'service_request_form.dart';

class ServiceProviderDetailScreen extends ConsumerStatefulWidget {
  final String providerId;
  const ServiceProviderDetailScreen({super.key, required this.providerId});

  @override
  ConsumerState<ServiceProviderDetailScreen> createState() =>
      _ServiceProviderDetailScreenState();
}

class _ServiceProviderDetailScreenState
    extends ConsumerState<ServiceProviderDetailScreen> {
  final ServiceService _service = ServiceService();
  ServiceProviderModel? _provider;
  bool _isLoading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadProvider();
  }

  Future<void> _loadProvider() async {
    setState(() { _isLoading = true; _error = null; });
    try {
      final provider = await _service.getProviderById(widget.providerId);
      if (mounted) setState(() { _provider = provider; _isLoading = false; });
    } catch (e) {
      if (mounted) setState(() { _error = e.toString(); _isLoading = false; });
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_isLoading) {
      return Scaffold(appBar: AppBar(), body: const Center(child: CircularProgressIndicator()));
    }
    if (_error != null || _provider == null) {
      return Scaffold(
        appBar: AppBar(),
        body: ErrorStateWidget(message: _error ?? 'Provider not found', onRetry: _loadProvider),
      );
    }

    final provider = _provider!;
    return Scaffold(
      appBar: AppBar(title: Text(provider.businessName)),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Center(
              child: AvatarWidget(
                imageUrl: provider.photo,
                name: provider.name,
                radius: 48,
                showBorder: true,
              ),
            ),
            const SizedBox(height: 16),
            Center(
              child: Column(
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Text(provider.businessName, style: Theme.of(context).textTheme.headlineSmall),
                      if (provider.isVerified) ...[
                        const SizedBox(width: 6),
                        const Icon(Icons.verified, size: 22, color: AppColors.primary),
                      ],
                    ],
                  ),
                  const SizedBox(height: 4),
                  Text(provider.name, style: Theme.of(context).textTheme.bodyMedium),
                ],
              ),
            ),
            const SizedBox(height: 16),
            Center(
              child: RatingBarIndicator(
                rating: provider.averageRating,
                itemCount: 5,
                itemSize: 24,
                itemBuilder: (_, __) => const Icon(Icons.star, color: AppColors.accent),
              ),
            ),
            Center(
              child: Text(
                '${provider.averageRating.toStringAsFixed(1)} (${provider.reviewCount} reviews)',
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ),
            const SizedBox(height: 20),
            _buildInfoCard(Icons.category, 'Category', provider.categoryName),
            _buildInfoCard(Icons.location_on, 'Area', '${provider.area}, ${provider.city}'),
            if (provider.phone != null)
              _buildInfoCard(Icons.phone, 'Phone', provider.phone!),
            if (provider.email != null)
              _buildInfoCard(Icons.email, 'Email', provider.email!),
            if (provider.description != null && provider.description!.isNotEmpty) ...[
              const SizedBox(height: 16),
              Text('About', style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: 8),
              Text(
                provider.description!,
                style: Theme.of(context).textTheme.bodyMedium?.copyWith(height: 1.5),
              ),
            ],
            const SizedBox(height: 24),
            if (provider.phone != null)
              SizedBox(
                width: double.infinity,
                child: CustomButton(
                  text: 'Call Provider',
                  icon: Icons.phone,
                  isOutlined: true,
                  onPressed: () async {
                    final uri = Uri.parse('tel:${provider.phone}');
                    if (await canLaunchUrl(uri)) launchUrl(uri);
                  },
                ),
              ),
            const SizedBox(height: 12),
            SizedBox(
              width: double.infinity,
              child: CustomButton(
                text: 'Request Service',
                icon: Icons.send,
                onPressed: () => _showRequestForm(context, provider),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildInfoCard(IconData icon, String label, String value) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Row(
        children: [
          Icon(icon, size: 20, color: AppColors.primary),
          const SizedBox(width: 12),
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(label, style: const TextStyle(fontSize: 11, color: AppColors.textSecondaryLight)),
              Text(value, style: Theme.of(context).textTheme.bodyMedium),
            ],
          ),
        ],
      ),
    );
  }

  void _showRequestForm(BuildContext context, ServiceProviderModel provider) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (context) => ServiceRequestForm(
        provider: provider,
        onRequestCreated: () {
          Navigator.pop(context);
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(
              content: Text('Service request created!'),
              backgroundColor: AppColors.success,
            ),
          );
        },
      ),
    );
  }
}
