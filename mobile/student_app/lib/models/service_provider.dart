class ServiceProviderModel {
  final String id;
  final String categoryId;
  final String categoryName;
  final String name;
  final String businessName;
  final String? phone;
  final String? email;
  final String? photo;
  final String? description;
  final String area;
  final String city;
  final double latitude;
  final double longitude;
  final double averageRating;
  final int reviewCount;
  final bool isVerified;
  final DateTime createdAt;

  ServiceProviderModel({
    required this.id,
    required this.categoryId,
    required this.categoryName,
    required this.name,
    required this.businessName,
    this.phone,
    this.email,
    this.photo,
    this.description,
    required this.area,
    required this.city,
    this.latitude = 0,
    this.longitude = 0,
    this.averageRating = 0,
    this.reviewCount = 0,
    this.isVerified = false,
    required this.createdAt,
  });

  factory ServiceProviderModel.fromJson(Map<String, dynamic> json) {
    return ServiceProviderModel(
      id: json['id']?.toString() ?? '',
      categoryId: json['category_id']?.toString() ?? '',
      categoryName: json['category_name'] ?? '',
      name: json['name'] ?? '',
      businessName: json['business_name'] ?? '',
      phone: json['phone'],
      email: json['email'],
      photo: json['photo'],
      description: json['description'],
      area: json['area'] ?? '',
      city: json['city'] ?? '',
      latitude: (json['latitude'] ?? 0).toDouble(),
      longitude: (json['longitude'] ?? 0).toDouble(),
      averageRating: (json['average_rating'] ?? 0).toDouble(),
      reviewCount: json['review_count'] ?? 0,
      isVerified: json['is_verified'] ?? false,
      createdAt: json['created_at'] != null ? DateTime.parse(json['created_at']) : DateTime.now(),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'category_id': categoryId,
      'category_name': categoryName,
      'name': name,
      'business_name': businessName,
      'phone': phone,
      'email': email,
      'photo': photo,
      'description': description,
      'area': area,
      'city': city,
      'latitude': latitude,
      'longitude': longitude,
      'average_rating': averageRating,
      'review_count': reviewCount,
      'is_verified': isVerified,
      'created_at': createdAt.toIso8601String(),
    };
  }
}
