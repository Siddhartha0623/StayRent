class User {
  final int id;
  final String uuid;
  final String fullName;
  final String email;
  final String phone;
  final String role;
  final String? profilePhoto;
  final String? location;
  final String? city;
  final String? state;
  final double? latitude;
  final double? longitude;
  final bool isVerified;
  final bool isActive;
  final String? emailVerifiedAt;
  final String? phoneVerifiedAt;
  final String createdAt;
  final String updatedAt;

  User({
    required this.id,
    required this.uuid,
    required this.fullName,
    required this.email,
    required this.phone,
    required this.role,
    this.profilePhoto,
    this.location,
    this.city,
    this.state,
    this.latitude,
    this.longitude,
    this.isVerified = false,
    this.isActive = true,
    this.emailVerifiedAt,
    this.phoneVerifiedAt,
    required this.createdAt,
    required this.updatedAt,
  });

  factory User.fromJson(Map<String, dynamic> json) {
    return User(
      id: json['id'] ?? 0,
      uuid: json['uuid'] ?? '',
      fullName: json['full_name'] ?? '',
      email: json['email'] ?? '',
      phone: json['phone'] ?? '',
      role: json['role'] ?? 'owner',
      profilePhoto: json['profile_photo'],
      location: json['location'],
      city: json['city'],
      state: json['state'],
      latitude: double.tryParse(json['latitude']?.toString() ?? ''),
      longitude: double.tryParse(json['longitude']?.toString() ?? ''),
      isVerified: json['is_verified'] == 1 || json['is_verified'] == true,
      isActive: json['is_active'] == 1 || json['is_active'] == true,
      emailVerifiedAt: json['email_verified_at'],
      phoneVerifiedAt: json['phone_verified_at'],
      createdAt: json['created_at'] ?? '',
      updatedAt: json['updated_at'] ?? '',
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'uuid': uuid,
    'full_name': fullName,
    'email': email,
    'phone': phone,
    'role': role,
    'profile_photo': profilePhoto,
    'location': location,
    'city': city,
    'state': state,
    'latitude': latitude,
    'longitude': longitude,
    'is_verified': isVerified,
    'is_active': isActive,
    'created_at': createdAt,
    'updated_at': updatedAt,
  };

  User copyWith({
    String? fullName,
    String? phone,
    String? profilePhoto,
    String? location,
    String? city,
    String? state,
    double? latitude,
    double? longitude,
  }) {
    return User(
      id: id,
      uuid: uuid,
      fullName: fullName ?? this.fullName,
      email: email,
      phone: phone ?? this.phone,
      role: role,
      profilePhoto: profilePhoto ?? this.profilePhoto,
      location: location ?? this.location,
      city: city ?? this.city,
      state: state ?? this.state,
      latitude: latitude ?? this.latitude,
      longitude: longitude ?? this.longitude,
      isVerified: isVerified,
      isActive: isActive,
      emailVerifiedAt: emailVerifiedAt,
      phoneVerifiedAt: phoneVerifiedAt,
      createdAt: createdAt,
      updatedAt: updatedAt,
    );
  }

  String get initials {
    final parts = fullName.split(' ');
    if (parts.length >= 2) return '${parts[0][0]}${parts[1][0]}'.toUpperCase();
    if (fullName.isNotEmpty) return fullName[0].toUpperCase();
    return '?';
  }
}
