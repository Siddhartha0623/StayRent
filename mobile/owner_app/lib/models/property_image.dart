import '../config/constants.dart';

class PropertyImage {
  final int id;
  final int propertyId;
  final String imagePath;
  final int displayOrder;
  final bool isPrimary;

  PropertyImage({
    required this.id,
    required this.propertyId,
    required this.imagePath,
    this.displayOrder = 0,
    this.isPrimary = false,
  });

  factory PropertyImage.fromJson(Map<String, dynamic> json) {
    return PropertyImage(
      id: json['id'] ?? 0,
      propertyId: json['property_id'] ?? 0,
      imagePath: json['image_path'] ?? json['url'] ?? '',
      displayOrder: json['display_order'] ?? 0,
      isPrimary: (json['is_primary'] ?? json['is_cover'] ?? false) == true ||
          json['is_cover'] == 1 ||
          json['is_primary'] == 1,
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'property_id': propertyId,
    'image_path': imagePath,
    'display_order': displayOrder,
    'is_primary': isPrimary,
  };

  String get fullUrl {
    if (imagePath.startsWith('http')) return imagePath;
    if (imagePath.startsWith('/')) {
      return ApiConstants.baseUrl.replaceAll('/api', '') + imagePath;
    }
    return ApiConstants.baseUrl.replaceAll('/api', '') + '/uploads/properties/$imagePath';
  }
}
