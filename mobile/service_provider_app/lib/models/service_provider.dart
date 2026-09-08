class ServiceProvider {
  final int id;
  final int userId;
  final int categoryId;
  final String categoryName;
  final String businessName;
  final String? description;
  final String? serviceArea;
  final double? latitude;
  final double? longitude;
  final bool isVerified;
  final bool isAvailable;
  final double rating;
  final int totalReviews;
  final int totalServicesCompleted;
  final String? userFirstName;
  final String? userLastName;
  final String? userProfileImage;
  final String? userEmail;
  final String? userPhone;

  ServiceProvider({
    required this.id,
    required this.userId,
    required this.categoryId,
    required this.categoryName,
    required this.businessName,
    this.description,
    this.serviceArea,
    this.latitude,
    this.longitude,
    this.isVerified = false,
    this.isAvailable = true,
    this.rating = 0.0,
    this.totalReviews = 0,
    this.totalServicesCompleted = 0,
    this.userFirstName,
    this.userLastName,
    this.userProfileImage,
    this.userEmail,
    this.userPhone,
  });

  String get userFullName =>
      '${userFirstName ?? ''} ${userLastName ?? ''}'.trim();

  factory ServiceProvider.fromJson(Map<String, dynamic> json) {
    return ServiceProvider(
      id: json['id'] ?? 0,
      userId: json['user'] ?? json['user_id'] ?? 0,
      categoryId: json['category'] ?? json['category_id'] ?? 0,
      categoryName: json['category_name'] ?? '',
      businessName: json['business_name'] ?? '',
      description: json['description'],
      serviceArea: json['service_area'],
      latitude: json['latitude']?.toDouble(),
      longitude: json['longitude']?.toDouble(),
      isVerified: json['is_verified'] ?? false,
      isAvailable: json['is_available'] ?? true,
      rating: (json['rating'] ?? 0.0).toDouble(),
      totalReviews: json['total_reviews'] ?? 0,
      totalServicesCompleted:
          json['total_services_completed'] ?? json['total_completed'] ?? 0,
      userFirstName: json['user_first_name'],
      userLastName: json['user_last_name'],
      userProfileImage: json['user_profile_image'],
      userEmail: json['user_email'],
      userPhone: json['user_phone'],
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'user': userId,
      'category': categoryId,
      'category_name': categoryName,
      'business_name': businessName,
      'description': description,
      'service_area': serviceArea,
      'latitude': latitude,
      'longitude': longitude,
      'is_verified': isVerified,
      'is_available': isAvailable,
      'rating': rating,
      'total_reviews': totalReviews,
      'total_services_completed': totalServicesCompleted,
    };
  }

  ServiceProvider copyWith({
    int? id,
    int? userId,
    int? categoryId,
    String? categoryName,
    String? businessName,
    String? description,
    String? serviceArea,
    double? latitude,
    double? longitude,
    bool? isVerified,
    bool? isAvailable,
    double? rating,
    int? totalReviews,
    int? totalServicesCompleted,
  }) {
    return ServiceProvider(
      id: id ?? this.id,
      userId: userId ?? this.userId,
      categoryId: categoryId ?? this.categoryId,
      categoryName: categoryName ?? this.categoryName,
      businessName: businessName ?? this.businessName,
      description: description ?? this.description,
      serviceArea: serviceArea ?? this.serviceArea,
      latitude: latitude ?? this.latitude,
      longitude: longitude ?? this.longitude,
      isVerified: isVerified ?? this.isVerified,
      isAvailable: isAvailable ?? this.isAvailable,
      rating: rating ?? this.rating,
      totalReviews: totalReviews ?? this.totalReviews,
      totalServicesCompleted:
          totalServicesCompleted ?? this.totalServicesCompleted,
    );
  }
}
