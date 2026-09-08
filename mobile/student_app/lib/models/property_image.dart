import '../config/constants.dart';

class PropertyImage {
  final String id;
  final String url;
  final String? alt;
  final bool isPrimary;
  final int sortOrder;

  PropertyImage({
    required this.id,
    required this.url,
    this.alt,
    this.isPrimary = false,
    this.sortOrder = 0,
  });

  factory PropertyImage.fromJson(Map<String, dynamic> json) {
    final rawUrl = (json['url'] ?? json['image_path'] ?? '').toString();
    return PropertyImage(
      id: json['id']?.toString() ?? '',
      url: ApiConstants.resolveAssetUrl(rawUrl),
      alt: json['alt'] ?? json['category']?.toString(),
      isPrimary: (json['is_primary'] ?? json['is_cover'] ?? false) as bool,
      sortOrder: (json['sort_order'] ?? json['display_order'] ?? 0) as int,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'url': url,
      'alt': alt,
      'is_primary': isPrimary,
      'sort_order': sortOrder,
    };
  }
}
