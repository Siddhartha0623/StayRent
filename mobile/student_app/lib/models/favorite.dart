class Favorite {
  final String id;
  final String propertyId;
  final String? propertyTitle;
  final String? propertyImage;
  final double? rent;
  final DateTime createdAt;

  Favorite({
    required this.id,
    required this.propertyId,
    this.propertyTitle,
    this.propertyImage,
    this.rent,
    required this.createdAt,
  });

  factory Favorite.fromJson(Map<String, dynamic> json) {
    return Favorite(
      id: json['id']?.toString() ?? '',
      propertyId: json['property_id']?.toString() ?? json['id']?.toString() ?? '',
      propertyTitle: json['property_title'],
      propertyImage: json['property_image'],
      rent: json['rent']?.toDouble(),
      createdAt: json['created_at'] != null ? DateTime.parse(json['created_at']) : DateTime.now(),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'property_id': propertyId,
      'property_title': propertyTitle,
      'property_image': propertyImage,
      'rent': rent,
      'created_at': createdAt.toIso8601String(),
    };
  }
}
