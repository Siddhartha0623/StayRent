import '../config/constants.dart';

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
  final String? address;
  final double latitude;
  final double longitude;
  final double averageRating;
  final int reviewCount;
  final bool isVerified;
  final double? distanceKm;
  final double? basePrice;
  final String? priceUnit;
  final int? experienceYears;
  final int? etaMinutes;
  final DateTime createdAt;

  ServiceProviderModel({
    required this.id,
    this.categoryId = '',
    this.categoryName = '',
    required this.name,
    required this.businessName,
    this.phone,
    this.email,
    this.photo,
    this.description,
    this.area = '',
    this.city = '',
    this.address,
    this.latitude = 0,
    this.longitude = 0,
    this.averageRating = 0,
    this.reviewCount = 0,
    this.isVerified = false,
    this.distanceKm,
    this.basePrice,
    this.priceUnit,
    this.experienceYears,
    this.etaMinutes,
    required this.createdAt,
  });

  factory ServiceProviderModel.fromJson(Map<String, dynamic> json) {
    final category = json['category'];
    final categoryMap = category is Map<String, dynamic> ? category : null;
    final rawPhoto = (json['profile_photo'] ?? json['photo'] ?? '').toString();
    DateTime createdAt;
    try {
      createdAt = json['created_at'] != null
          ? DateTime.parse(json['created_at'].toString())
          : DateTime.now();
    } catch (_) {
      createdAt = DateTime.now();
    }
    return ServiceProviderModel(
      id: json['id']?.toString() ?? '',
      categoryId: json['category_id']?.toString() ??
          categoryMap?['id']?.toString() ??
          '',
      categoryName: json['category_name'] ??
          categoryMap?['name']?.toString() ??
          '',
      name: json['name'] ?? '',
      businessName: json['business_name'] ?? json['name'] ?? '',
      phone: json['phone'] ?? json['phone_number'],
      email: json['email'],
      photo: ApiConstants.resolveAssetUrl(rawPhoto.isEmpty ? null : rawPhoto),
      description: json['description'],
      area: json['service_area'] ?? json['area'] ?? '',
      city: json['city'] ?? '',
      address: json['address'],
      latitude: (json['latitude'] as num?)?.toDouble() ?? 0,
      longitude: (json['longitude'] as num?)?.toDouble() ?? 0,
      averageRating: (json['rating'] ?? json['average_rating'] ?? 0).toDouble(),
      reviewCount: json['total_reviews'] ?? json['review_count'] ?? 0,
      isVerified: json['is_verified'] ?? false,
      distanceKm: (json['distance_km'] ?? json['distance'])?.toDouble(),
      basePrice: (json['base_price'] ?? json['min_price'])?.toDouble(),
      priceUnit: json['price_unit'],
      experienceYears: json['experience_years'],
      etaMinutes: json['eta_minutes'],
      createdAt: createdAt,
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
      'address': address,
      'latitude': latitude,
      'longitude': longitude,
      'average_rating': averageRating,
      'review_count': reviewCount,
      'is_verified': isVerified,
      'distance_km': distanceKm,
      'base_price': basePrice,
      'price_unit': priceUnit,
      'experience_years': experienceYears,
      'eta_minutes': etaMinutes,
      'created_at': createdAt.toIso8601String(),
    };
  }
}
