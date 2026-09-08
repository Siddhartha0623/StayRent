import '../config/constants.dart';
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
    final owner = json['owner'];
    final ownerMap = owner is Map<String, dynamic> ? owner : null;
    return Property(
      id: json['id']?.toString() ?? '',
      ownerId: json['owner_id']?.toString() ?? ownerMap?['id']?.toString() ?? '',
      ownerName: json['owner_name'] ?? ownerMap?['name'] ?? '',
      ownerPhoto: _resolveOwnerPhoto(json['owner_photo'] ?? ownerMap?['photo']),
      ownerVerified: (json['owner_verified'] ?? ownerMap?['verified'] ?? false) as bool,
      title: json['title'] ?? '',
      description: json['description'] ?? '',
      propertyType: json['property_type'] ?? '',
      roomType: json['room_type'] ?? '',
      rent: (json['rent'] ?? json['rent_amount'] ?? 0).toDouble(),
      deposit: (json['deposit'] ?? json['deposit_amount'] ?? 0).toDouble(),
      city: json['city'] ?? '',
      area: json['area'] ?? '',
      fullAddress: json['full_address'] ?? json['address'] ?? '',
      latitude: (json['latitude'] ?? 0).toDouble(),
      longitude: (json['longitude'] ?? 0).toDouble(),
      furnished: json['furnished'] ?? json['furnishing_status'] != null && (json['furnishing_status'] == 'fully_furnished'),
      parkingAvailable: json['parking_available'] ?? false,
      foodIncluded: json['food_included'] ?? false,
      wifiIncluded: json['wifi_included'] ?? false,
      amenities: _parseAmenities(json['amenities']),
      images: _parseImages(json),
      averageRating: (json['average_rating'] ?? 0).toDouble(),
      reviewCount: json['review_count'] ?? json['total_reviews'] ?? 0,
      availableRooms: json['available_rooms'] ?? json['total_rooms'] ?? 0,
      isActive: (json['is_active'] ?? json['is_available'] ?? true) as bool,
      isFeatured: (json['is_featured'] ?? false) as bool,
      distance: json['distance']?.toDouble(),
      createdAt: json['created_at'] != null ? DateTime.parse(json['created_at'].toString()) : DateTime.now(),
      updatedAt: json['updated_at'] != null ? DateTime.parse(json['updated_at'].toString()) : DateTime.now(),
    );
  }

  static String? _resolveOwnerPhoto(dynamic value) {
    if (value is String && value.isNotEmpty) {
      return ApiConstants.resolveAssetUrl(value);
    }
    return null;
  }

  static List<PropertyImage> _parseImages(Map<String, dynamic> json) {
    final raw = json['images'];
    if (raw is List && raw.isNotEmpty) {
      return raw.map((e) => PropertyImage.fromJson(e)).toList();
    }
    final primary = json['primary_image'];
    if (primary is String && primary.isNotEmpty) {
      return [
        PropertyImage(
          id: 'primary',
          url: ApiConstants.resolveAssetUrl(primary),
          isPrimary: true,
        ),
      ];
    }
    return [];
  }

  static List<String> _parseAmenities(dynamic value) {
    if (value == null) return [];
    if (value is List) {
      final result = <String>[];
      for (final item in value) {
        if (item is Map) {
          final name = item['name'];
          if (name != null) result.add(name.toString());
        } else {
          result.add(item.toString());
        }
      }
      return result;
    }
    return [];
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
