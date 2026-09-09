import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:go_router/go_router.dart';
import 'package:latlong2/latlong.dart' as latlong;
import '../../config/theme.dart';
import '../../config/constants.dart';
import '../../models/property.dart';
import '../../models/review.dart';
import '../../services/property_service.dart';
import '../../providers/favorite_provider.dart';
import '../../providers/message_provider.dart';
import '../../utils/formatters.dart';
import '../../utils/helpers.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/avatar_widget.dart';
import '../../widgets/badge_widget.dart';
import '../../widgets/error_widget.dart';
import 'booking_form_sheet.dart';

class PropertyDetailScreen extends ConsumerStatefulWidget {
  final String propertyId;
  const PropertyDetailScreen({super.key, required this.propertyId});

  @override
  ConsumerState<PropertyDetailScreen> createState() =>
      _PropertyDetailScreenState();
}

class _PropertyDetailScreenState extends ConsumerState<PropertyDetailScreen> {
  final PropertyService _service = PropertyService();
  Property? _property;
  List<Review> _reviews = [];
  bool _isLoading = true;
  String? _error;
  final PageController _pageController = PageController();
  int _currentImageIndex = 0;

  @override
  void initState() {
    super.initState();
    _loadData();
  }

  Future<void> _loadData() async {
    setState(() {
      _isLoading = true;
      _error = null;
    });
    try {
      final results = await Future.wait([
        _service.getPropertyById(widget.propertyId),
        _service.getReviews(widget.propertyId),
      ]);
      if (mounted) {
        setState(() {
          _property = results[0] as Property;
          _reviews = results[1] as List<Review>;
          _isLoading = false;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _error = e.toString();
          _isLoading = false;
        });
      }
    }
  }

  @override
  void dispose() {
    _pageController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (_isLoading) {
      return Scaffold(
        appBar: AppBar(),
        body: const Center(child: CircularProgressIndicator()),
      );
    }

    if (_error != null || _property == null) {
      return Scaffold(
        appBar: AppBar(),
        body: ErrorStateWidget(
          message: _error ?? 'Property not found',
          onRetry: _loadData,
        ),
      );
    }

    final property = _property!;
    final favState = ref.watch(favoriteProvider);

    return Scaffold(
      body: CustomScrollView(
        slivers: [
          _buildImageCarousel(property),
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  _buildHeader(property),
                  const SizedBox(height: 16),
                  _buildPriceInfo(property),
                  const SizedBox(height: 20),
                  _buildOwnerInfo(property),
                  const SizedBox(height: 20),
                  _buildDescription(property),
                  const SizedBox(height: 20),
                  _buildAmenities(property),
                  const SizedBox(height: 20),
                  _buildLocationMap(property),
                  const SizedBox(height: 20),
                  _buildReviewsSection(),
                  const SizedBox(height: 100),
                ],
              ),
            ),
          ),
        ],
      ),
      bottomSheet: Container(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        decoration: BoxDecoration(
          color: Theme.of(context).scaffoldBackgroundColor,
          boxShadow: [
            BoxShadow(
              color: Colors.black.withValues(alpha: 0.05),
              blurRadius: 10,
              offset: const Offset(0, -2),
            ),
          ],
        ),
        child: SafeArea(
          child: Row(
            children: [
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    '${AppConstants.defaultCurrency}${property.rent.round()}',
                    style: Theme.of(context).textTheme.titleLarge?.copyWith(
                          fontWeight: FontWeight.bold,
                          color: AppColors.primary,
                        ),
                  ),
                  Text(
                    '/month',
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                ],
              ),
              const SizedBox(width: 16),
              Expanded(
                child: CustomButton(
                  text: 'Book Now',
                  onPressed: () => _showBookingSheet(context),
                ),
              ),
              const SizedBox(width: 8),
              IconButton(
                onPressed: () => _startChat(property),
                icon: const Icon(
                  Icons.chat_bubble_outline,
                  color: AppColors.primary,
                  size: 26,
                ),
                tooltip: 'Message owner',
              ),
              const SizedBox(width: 8),
              IconButton(
                onPressed: () {
                  ref
                      .read(favoriteProvider.notifier)
                      .toggleFavorite(property.id);
                },
                icon: Icon(
                  favState.isFavorite(property.id)
                      ? Icons.favorite
                      : Icons.favorite_border,
                  color: favState.isFavorite(property.id)
                      ? AppColors.error
                      : AppColors.textSecondaryLight,
                  size: 28,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildImageCarousel(Property property) {
    final images = property.images.isNotEmpty
        ? property.images
        : [null];
    return SliverAppBar(
      expandedHeight: 300,
      pinned: true,
      flexibleSpace: FlexibleSpaceBar(
        background: Stack(
          children: [
            PageView.builder(
              controller: _pageController,
              itemCount: images.length,
              onPageChanged: (i) => setState(() => _currentImageIndex = i),
              itemBuilder: (context, index) {
                final img = images[index];
                if (img == null) {
                  return Container(
                    color: AppColors.borderLight,
                    child: const Icon(Icons.home,
                        size: 64, color: AppColors.textHintLight),
                  );
                }
                return CachedNetworkImage(
                  imageUrl: img.url,
                  fit: BoxFit.cover,
                  width: double.infinity,
                  placeholder: (_, __) => Container(
                    color: AppColors.borderLight,
                    child:
                        const Center(child: CircularProgressIndicator(strokeWidth: 2)),
                  ),
                  errorWidget: (_, __, ___) => Container(
                    color: AppColors.borderLight,
                    child: const Icon(Icons.broken_image,
                        size: 48, color: AppColors.textHintLight),
                  ),
                );
              },
            ),
            if (images.length > 1)
              Positioned(
                bottom: 12,
                left: 0,
                right: 0,
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: List.generate(
                    images.length,
                    (i) => Container(
                      width: i == _currentImageIndex ? 24 : 8,
                      height: 8,
                      margin: const EdgeInsets.symmetric(horizontal: 2),
                      decoration: BoxDecoration(
                        color: i == _currentImageIndex
                            ? Colors.white
                            : Colors.white.withValues(alpha: 0.5),
                        borderRadius: BorderRadius.circular(4),
                      ),
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _buildHeader(Property property) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(property.title,
                  style: Theme.of(context).textTheme.headlineSmall),
            ),
            PropertyBadgeWidget(text: property.propertyType),
          ],
        ),
        const SizedBox(height: 4),
        Row(
          children: [
            const Icon(Icons.location_on, size: 16, color: AppColors.secondary),
            const SizedBox(width: 4),
            Text('${property.area}, ${property.city}',
                style: Theme.of(context).textTheme.bodyMedium),
          ],
        ),
        if (property.distance != null) ...[
          const SizedBox(height: 4),
          Row(
            children: [
              const Icon(Icons.near_me, size: 16, color: AppColors.primary),
              const SizedBox(width: 4),
              Text(
                '${Helpers.formatDistance(property.distance!)} away',
                style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                      color: AppColors.primary,
                      fontWeight: FontWeight.w600,
                    ),
              ),
            ],
          ),
        ],
        const SizedBox(height: 8),
        Wrap(
          spacing: 8,
          runSpacing: 4,
          children: [
            PropertyBadgeWidget(text: property.roomType, color: AppColors.secondary),
            PropertyBadgeWidget(
              text: property.furnished ? 'Furnished' : 'Unfurnished',
              color: property.furnished ? AppColors.success : AppColors.textHintLight,
            ),
            if (property.foodIncluded)
              const PropertyBadgeWidget(text: 'Food Included', color: AppColors.accent),
            if (property.wifiIncluded)
              const PropertyBadgeWidget(text: 'WiFi', color: AppColors.info),
          ],
        ),
      ],
    );
  }

  Widget _buildPriceInfo(Property property) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppColors.primaryLight.withValues(alpha: 0.05),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.primaryLight.withValues(alpha: 0.2)),
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              children: [
                const Text('Rent', style: TextStyle(fontSize: 12, color: AppColors.textSecondaryLight)),
                const SizedBox(height: 4),
                Text(
                  '${AppConstants.defaultCurrency}${property.rent.round()}',
                  style: const TextStyle(
                      fontSize: 20, fontWeight: FontWeight.bold, color: AppColors.primary),
                ),
                const Text('/month', style: TextStyle(fontSize: 11, color: AppColors.textSecondaryLight)),
              ],
            ),
          ),
          Container(
            width: 1,
            height: 50,
            color: AppColors.borderLight,
          ),
          Expanded(
            child: Column(
              children: [
                const Text('Deposit', style: TextStyle(fontSize: 12, color: AppColors.textSecondaryLight)),
                const SizedBox(height: 4),
                Text(
                  '${AppConstants.defaultCurrency}${property.deposit.round()}',
                  style: const TextStyle(fontSize: 20, fontWeight: FontWeight.bold),
                ),
                const Text('one-time', style: TextStyle(fontSize: 11, color: AppColors.textSecondaryLight)),
              ],
            ),
          ),
          Container(
            width: 1,
            height: 50,
            color: AppColors.borderLight,
          ),
          Expanded(
            child: Column(
              children: [
                const Text('Rooms', style: TextStyle(fontSize: 12, color: AppColors.textSecondaryLight)),
                const SizedBox(height: 4),
                Text(
                  '${property.availableRooms}',
                  style: const TextStyle(fontSize: 20, fontWeight: FontWeight.bold),
                ),
                const Text('available', style: TextStyle(fontSize: 11, color: AppColors.textSecondaryLight)),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildOwnerInfo(Property property) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Theme.of(context).cardTheme.color,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: Theme.of(context).dividerTheme.color ?? AppColors.borderLight),
      ),
      child: Row(
        children: [
          AvatarWidget(
            imageUrl: property.ownerPhoto,
            name: property.ownerName,
            radius: 24,
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Text(property.ownerName,
                        style: Theme.of(context).textTheme.titleSmall),
                    if (property.ownerVerified) ...[
                      const SizedBox(width: 4),
                      const Icon(Icons.verified, size: 16, color: AppColors.primary),
                    ],
                  ],
                ),
                const Text('Property Owner',
                    style: TextStyle(fontSize: 12, color: AppColors.textSecondaryLight)),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildDescription(Property property) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text('Description', style: Theme.of(context).textTheme.titleLarge),
        const SizedBox(height: 8),
        Text(property.description,
            style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                  color: Theme.of(context).textTheme.bodySmall?.color,
                  height: 1.5,
                )),
      ],
    );
  }

  Widget _buildAmenities(Property property) {
    if (property.amenities.isEmpty) return const SizedBox.shrink();
    final amenityIcons = {
      'wifi': Icons.wifi,
      'parking': Icons.local_parking,
      'ac': Icons.ac_unit,
      'furnished': Icons.chair,
      'food': Icons.restaurant,
      'laundry': Icons.local_laundry_service,
      'security': Icons.security,
      'power_backup': Icons.power,
      'water_supply': Icons.water_drop,
      'gym': Icons.fitness_center,
    };
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text('Amenities', style: Theme.of(context).textTheme.titleLarge),
        const SizedBox(height: 12),
        Wrap(
          spacing: 12,
          runSpacing: 12,
          children: property.amenities.map((amenity) {
            final icon = amenityIcons[amenity.toLowerCase()] ?? Icons.check_circle_outline;
            return Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              decoration: BoxDecoration(
                color: AppColors.primaryLight.withValues(alpha: 0.05),
                borderRadius: BorderRadius.circular(8),
                border: Border.all(color: AppColors.primaryLight.withValues(alpha: 0.2)),
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(icon, size: 16, color: AppColors.primary),
                  const SizedBox(width: 6),
                  Text(amenity, style: Theme.of(context).textTheme.bodySmall),
                ],
              ),
            );
          }).toList(),
        ),
      ],
    );
  }

  Widget _buildLocationMap(Property property) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text('Location', style: Theme.of(context).textTheme.titleLarge),
        const SizedBox(height: 12),
        ClipRRect(
          borderRadius: BorderRadius.circular(12),
          child: SizedBox(
            height: 200,
            child: FlutterMap(
              options: MapOptions(
                initialCenter: latlong.LatLng(property.latitude, property.longitude),
                initialZoom: 15,
                interactionOptions: const InteractionOptions(flags: InteractiveFlag.all & ~InteractiveFlag.rotate),
              ),
              children: [
                TileLayer(
                  urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
                  userAgentPackageName: 'com.stayrent.app',
                ),
                MarkerLayer(
                  markers: [
                    Marker(
                      point: latlong.LatLng(property.latitude, property.longitude),
                      width: 40,
                      height: 40,
                      child: const Icon(
                        Icons.location_pin,
                        color: AppColors.error,
                        size: 40,
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 8),
        Row(
          children: [
            const Icon(Icons.location_on, size: 16, color: AppColors.secondary),
            const SizedBox(width: 4),
            Expanded(
              child: Text(property.fullAddress,
                  style: Theme.of(context).textTheme.bodyMedium),
            ),
          ],
        ),
      ],
    );
  }

  Widget _buildReviewsSection() {
    final avgRating = _property!.averageRating;
    final count = _property!.reviewCount;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text('Reviews', style: Theme.of(context).textTheme.titleLarge),
            if (count > 0)
              Row(
                children: [
                  const Icon(Icons.star, size: 20, color: AppColors.accent),
                  const SizedBox(width: 4),
                  Text(
                    '${avgRating.toStringAsFixed(1)} ($count)',
                    style: Theme.of(context).textTheme.titleSmall,
                  ),
                ],
              ),
          ],
        ),
        const SizedBox(height: 12),
        if (_reviews.isEmpty)
          const Padding(
            padding: EdgeInsets.symmetric(vertical: 16),
            child: Center(
              child: Text('No reviews yet',
                  style: TextStyle(color: AppColors.textHintLight)),
            ),
          )
        else
          ..._reviews.map((review) => _buildReviewItem(review)),
      ],
    );
  }

  Widget _buildReviewItem(Review review) {
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Theme.of(context).cardTheme.color,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: Theme.of(context).dividerTheme.color ?? AppColors.borderLight),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              AvatarWidget(
                imageUrl: review.userPhoto,
                name: review.userName,
                radius: 18,
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(review.userName,
                        style: Theme.of(context).textTheme.titleSmall),
                    Text(
                      Formatters.timeAgo(review.createdAt),
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                  ],
                ),
              ),
              Row(
                children: List.generate(5, (i) {
                  return Icon(
                    i < review.rating.round()
                        ? Icons.star
                        : Icons.star_border,
                    size: 16,
                    color: AppColors.accent,
                  );
                }),
              ),
            ],
          ),
          if (review.comment != null && review.comment!.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(review.comment!,
                style: Theme.of(context).textTheme.bodyMedium),
          ],
        ],
      ),
    );
  }

  Future<void> _startChat(Property property) async {
    final ownerId = property.ownerId;
    if (ownerId.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Property owner is not available'),
          backgroundColor: AppColors.error,
        ),
      );
      return;
    }
    final conversationId = await ref
        .read(messageProvider.notifier)
        .startConversation(receiverId: ownerId, propertyId: property.id);
    if (conversationId == null) return;
    if (!mounted) return;
    context.push('/chat/$conversationId?receiverId=$ownerId');
  }

  void _showBookingSheet(BuildContext context) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (context) => BookingFormSheet(
        property: _property!,
        onBooked: () {
          Navigator.pop(context);
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(
              content: Text('Booking request sent!'),
              backgroundColor: AppColors.success,
            ),
          );
        },
      ),
    );
  }
}
