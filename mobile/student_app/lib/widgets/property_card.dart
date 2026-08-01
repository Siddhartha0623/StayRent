import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:cached_network_image/cached_network_image.dart';
import '../config/theme.dart';
import '../models/property.dart';
import '../utils/helpers.dart';
import 'badge_widget.dart';

class PropertyCardWidget extends StatelessWidget {
  final Property property;
  final bool showFavorite;
  final VoidCallback? onFavoriteToggle;
  final bool isFavorite;

  const PropertyCardWidget({
    super.key,
    required this.property,
    this.showFavorite = true,
    this.onFavoriteToggle,
    this.isFavorite = false,
  });

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: () => context.push('/property/${property.id}'),
      child: Container(
        decoration: BoxDecoration(
          color: Theme.of(context).cardTheme.color,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(
            color: Theme.of(context).dividerTheme.color ?? AppColors.borderLight,
          ),
        ),
        clipBehavior: Clip.antiAlias,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            _buildImage(context),
            _buildContent(context),
          ],
        ),
      ),
    );
  }

  Widget _buildImage(BuildContext context) {
    return Stack(
      children: [
        AspectRatio(
          aspectRatio: 16 / 10,
          child: property.primaryImageUrl != null
              ? CachedNetworkImage(
                  imageUrl: property.primaryImageUrl!,
                  fit: BoxFit.cover,
                  width: double.infinity,
                  placeholder: (_, __) => Container(
                    color: AppColors.borderLight,
                    child: const Center(
                      child: CircularProgressIndicator(strokeWidth: 2),
                    ),
                  ),
                  errorWidget: (_, __, ___) => Container(
                    color: AppColors.borderLight,
                    child: const Icon(Icons.home, size: 40, color: AppColors.textHintLight),
                  ),
                )
              : Container(
                  color: AppColors.borderLight,
                  child: const Icon(Icons.home, size: 40, color: AppColors.textHintLight),
                ),
        ),
        Positioned(
          top: 8,
          left: 8,
          child: PropertyBadgeWidget(
            text: property.roomType,
            color: AppColors.primary,
          ),
        ),
        if (property.propertyType.isNotEmpty)
          Positioned(
            top: 8,
            right: showFavorite ? 48 : 8,
            child: PropertyBadgeWidget(
              text: property.propertyType,
              color: AppColors.secondary,
            ),
          ),
        if (showFavorite)
          Positioned(
            bottom: 8,
            right: 8,
            child: GestureDetector(
              onTap: onFavoriteToggle,
              child: Container(
                padding: const EdgeInsets.all(6),
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.9),
                  shape: BoxShape.circle,
                ),
                child: Icon(
                  isFavorite ? Icons.favorite : Icons.favorite_border,
                  color: isFavorite ? AppColors.error : AppColors.textSecondaryLight,
                  size: 20,
                ),
              ),
            ),
          ),
      ],
    );
  }

  Widget _buildContent(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.all(12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            property.title,
            style: Theme.of(context).textTheme.titleMedium,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
          ),
          const SizedBox(height: 4),
          Row(
            children: [
              Icon(
                Icons.location_on_outlined,
                size: 14,
                color: Theme.of(context).textTheme.bodySmall?.color,
              ),
              const SizedBox(width: 2),
              Expanded(
                child: Text(
                  '${property.area}, ${property.city}',
                  style: Theme.of(context).textTheme.bodySmall,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
              if (property.distance != null) ...[
                const SizedBox(width: 4),
                Text(
                  Helpers.formatDistance(property.distance!),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(
                        color: AppColors.primary,
                        fontWeight: FontWeight.w600,
                      ),
                ),
              ],
            ],
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Text(
                '\u20B9${property.rent.round()}',
                style: Theme.of(context).textTheme.titleMedium?.copyWith(
                      color: AppColors.primary,
                      fontWeight: FontWeight.bold,
                    ),
              ),
              Text(
                '/month',
                style: Theme.of(context).textTheme.bodySmall,
              ),
              const Spacer(),
              if (property.averageRating > 0) ...[
                const Icon(Icons.star, size: 16, color: AppColors.accent),
                const SizedBox(width: 2),
                Text(
                  property.averageRating.toStringAsFixed(1),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(
                        fontWeight: FontWeight.w600,
                      ),
                ),
                Text(
                  ' (${property.reviewCount})',
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              ],
            ],
          ),
        ],
      ),
    );
  }
}
