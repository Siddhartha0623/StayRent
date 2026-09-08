import 'property_image.dart';

class Property {
  final int id;
  final int ownerId;
  final String title;
  final String description;
  final String propertyType;
  final String roomType;
  final String address;
  final String city;
  final String state;
  final double? latitude;
  final double? longitude;
  final double rentAmount;
  final double depositAmount;
  final String? availableFrom;
  final bool isAvailable;
  final bool isFeatured;
  final int totalRooms;
  final int totalBathrooms;
  final int? floorNumber;
  final int? totalFloors;
  final String furnishingStatus;
  final List<PropertyImage> images;
  final List<String> amenities;
  final double averageRating;
  final int totalReviews;
  final int totalBookings;
  final String createdAt;
  final String updatedAt;

  Property({
    required this.id,
    required this.ownerId,
    required this.title,
    required this.description,
    required this.propertyType,
    required this.roomType,
    required this.address,
    required this.city,
    required this.state,
    this.latitude,
    this.longitude,
    required this.rentAmount,
    required this.depositAmount,
    this.availableFrom,
    this.isAvailable = true,
    this.isFeatured = false,
    this.totalRooms = 1,
    this.totalBathrooms = 1,
    this.floorNumber,
    this.totalFloors,
    this.furnishingStatus = 'unfurnished',
    this.images = const [],
    this.amenities = const [],
    this.averageRating = 0,
    this.totalReviews = 0,
    this.totalBookings = 0,
    required this.createdAt,
    required this.updatedAt,
  });

  factory Property.fromJson(Map<String, dynamic> json) {
    final owner = json['owner'];
    final ownerId = json['owner_id'] ??
        (owner is Map<String, dynamic> ? owner['id'] : 0) ??
        0;
    return Property(
      id: json['id'] ?? 0,
      ownerId: ownerId,
      title: json['title'] ?? '',
      description: json['description'] ?? '',
      propertyType: json['property_type'] ?? json['property_type_name'] ?? '',
      roomType: json['room_type'] ?? json['room_type_name'] ?? '',
      address: json['address'] ?? '',
      city: json['city'] ?? '',
      state: json['state'] ?? '',
      latitude: json['latitude']?.toDouble(),
      longitude: json['longitude']?.toDouble(),
      rentAmount: double.tryParse(json['rent_amount'].toString()) ?? 0,
      depositAmount: double.tryParse(json['deposit_amount'].toString()) ?? 0,
      availableFrom: json['available_from'],
      isAvailable: json['is_available'] == 1 || json['is_available'] == true,
      isFeatured: json['is_featured'] == 1 || json['is_featured'] == true,
      totalRooms: json['total_rooms'] ?? 1,
      totalBathrooms: json['total_bathrooms'] ?? 1,
      floorNumber: json['floor_number'],
      totalFloors: json['total_floors'],
      furnishingStatus: json['furnishing_status'] ?? 'unfurnished',
      images: (json['images'] as List<dynamic>?)
          ?.map((e) => PropertyImage.fromJson(e))
          .toList() ?? [],
      amenities: _parseAmenities(json['amenities']),
      averageRating: double.tryParse(json['average_rating']?.toString() ?? '0') ?? 0,
      totalReviews: json['total_reviews'] ?? 0,
      totalBookings: json['total_bookings'] ?? 0,
      createdAt: json['created_at'] ?? '',
      updatedAt: json['updated_at'] ?? '',
    );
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

  Map<String, dynamic> toJson() => {
    'title': title,
    'description': description,
    'property_type': propertyType,
    'room_type': roomType,
    'address': address,
    'city': city,
    'state': state,
    'latitude': latitude,
    'longitude': longitude,
    'rent_amount': rentAmount,
    'deposit_amount': depositAmount,
    'available_from': availableFrom,
    'is_available': isAvailable,
    'total_rooms': totalRooms,
    'total_bathrooms': totalBathrooms,
    'floor_number': floorNumber,
    'total_floors': totalFloors,
    'furnishing_status': furnishingStatus,
    'amenities': amenities,
  };

  String get primaryImageUrl {
    final primary = images.where((i) => i.isPrimary).firstOrNull;
    if (primary != null) return primary.fullUrl;
    if (images.isNotEmpty) return images.first.fullUrl;
    return '';
  }

  String get furnishingLabel {
    switch (furnishingStatus) {
      case 'fully_furnished': return 'Fully Furnished';
      case 'semi_furnished': return 'Semi Furnished';
      default: return 'Unfurnished';
    }
  }
}
