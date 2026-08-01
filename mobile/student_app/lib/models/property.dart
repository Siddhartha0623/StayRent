import 'property_image.dart';

class Property {
  final String id;
  final String ownerId;
  final String ownerName;
  final String? ownerPhoto;
  final bool ownerVerified;
  final String title;
  final String description;
  final String propertyType;
  final String roomType;
  final double rent;
  final double deposit;
  final String city;
  final String area;
  final String fullAddress;
  final double latitude;
  final double longitude;
  final bool furnished;
  final bool parkingAvailable;
  final bool foodIncluded;
  final bool wifiIncluded;
  final List<String> amenities;
  final List<PropertyImage> images;
  final double averageRating;
  final int reviewCount;
  final int availableRooms;
  final bool isActive;
  final bool isFeatured;
  final double? distance;
  final DateTime createdAt;
  final DateTime updatedAt;

  Property({
    required this.id,
    required this.ownerId,
    required this.ownerName,
    this.ownerPhoto,
    this.ownerVerified = false,
    required this.title,
    required this.description,
    required this.propertyType,
    required this.roomType,
    required this.rent,
    this.deposit = 0,
    required this.city,
    required this.area,
    required this.fullAddress,
    required this.latitude,
    required this.longitude,
    this.furnished = false,
    this.parkingAvailable = false,
    this.foodIncluded = false,
    this.wifiIncluded = false,
    this.amenities = const [],
    this.images = const [],
    this.averageRating = 0,
    this.reviewCount = 0,
    this.availableRooms = 0,
    this.isActive = true,
    this.isFeatured = false,
    this.distance,
    required this.createdAt,
    required this.updatedAt,
  });

  factory Property.fromJson(Map<String, dynamic> json) {
    return Property(
      id: json['id']?.toString() ?? '',
      ownerId: json['owner_id']?.toString() ?? '',
      ownerName: json['owner_name'] ?? '',
      ownerPhoto: json['owner_photo'],
      ownerVerified: json['owner_verified'] ?? false,
      title: json['title'] ?? '',
      description: json['description'] ?? '',
      propertyType: json['property_type'] ?? '',
      roomType: json['room_type'] ?? '',
      rent: (json['rent'] ?? 0).toDouble(),
      deposit: (json['deposit'] ?? 0).toDouble(),
      city: json['city'] ?? '',
      area: json['area'] ?? '',
      fullAddress: json['full_address'] ?? '',
      latitude: (json['latitude'] ?? 0).toDouble(),
      longitude: (json['longitude'] ?? 0).toDouble(),
      furnished: json['furnished'] ?? false,
      parkingAvailable: json['parking_available'] ?? false,
      foodIncluded: json['food_included'] ?? false,
      wifiIncluded: json['wifi_included'] ?? false,
      amenities: (json['amenities'] as List<dynamic>?)?.map((e) => e.toString()).toList() ?? [],
      images: (json['images'] as List<dynamic>?)?.map((e) => PropertyImage.fromJson(e)).toList() ?? [],
      averageRating: (json['average_rating'] ?? 0).toDouble(),
      reviewCount: json['review_count'] ?? 0,
      availableRooms: json['available_rooms'] ?? 0,
      isActive: json['is_active'] ?? true,
      isFeatured: json['is_featured'] ?? false,
      distance: json['distance']?.toDouble(),
      createdAt: json['created_at'] != null ? DateTime.parse(json['created_at']) : DateTime.now(),
      updatedAt: json['updated_at'] != null ? DateTime.parse(json['updated_at']) : DateTime.now(),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'owner_id': ownerId,
      'owner_name': ownerName,
      'owner_photo': ownerPhoto,
      'owner_verified': ownerVerified,
      'title': title,
      'description': description,
      'property_type': propertyType,
      'room_type': roomType,
      'rent': rent,
      'deposit': deposit,
      'city': city,
      'area': area,
      'full_address': fullAddress,
      'latitude': latitude,
      'longitude': longitude,
      'furnished': furnished,
      'parking_available': parkingAvailable,
      'food_included': foodIncluded,
      'wifi_included': wifiIncluded,
      'amenities': amenities,
      'images': images.map((e) => e.toJson()).toList(),
      'average_rating': averageRating,
      'review_count': reviewCount,
      'available_rooms': availableRooms,
      'is_active': isActive,
      'is_featured': isFeatured,
      'distance': distance,
      'created_at': createdAt.toIso8601String(),
      'updated_at': updatedAt.toIso8601String(),
    };
  }

  String? get primaryImageUrl {
    if (images.isEmpty) return null;
    final primary = images.where((i) => i.isPrimary).toList();
    if (primary.isNotEmpty) return primary.first.url;
    return images.first.url;
  }
}
