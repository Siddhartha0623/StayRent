class User {
  final String id;
  final String uuid;
  final String name;
  final String email;
  final String phone;
  final String? profilePhoto;
  final String role;
  final String? location;
  final String? city;
  final String? state;
  final double? latitude;
  final double? longitude;
  final bool isVerified;
  final bool isActive;
  final DateTime? lastLoginAt;
  final DateTime? createdAt;

  User({
    required this.id,
    this.uuid = '',
    required this.name,
    required this.email,
    this.phone = '',
    this.profilePhoto,
    this.role = 'student',
    this.location,
    this.city,
    this.state,
    this.latitude,
    this.longitude,
    this.isVerified = false,
    this.isActive = true,
    this.lastLoginAt,
    this.createdAt,
  });

  factory User.fromJson(Map<String, dynamic> json) {
    return User(
      id: json['id']?.toString() ?? '',
      uuid: json['uuid'] ?? '',
      name: json['full_name'] ?? json['name'] ?? '',
      email: json['email'] ?? '',
      phone: json['phone'] ?? '',
      profilePhoto: json['profile_photo'],
      role: json['role'] ?? 'student',
      location: json['location'],
      city: json['city'],
      state: json['state'],
      latitude: json['latitude'] != null ? double.tryParse(json['latitude'].toString()) : null,
      longitude: json['longitude'] != null ? double.tryParse(json['longitude'].toString()) : null,
      isVerified: json['is_verified'] ?? false,
      isActive: json['is_active'] ?? true,
      lastLoginAt: json['last_login_at'] != null ? DateTime.tryParse(json['last_login_at']) : null,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at']) : null,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'uuid': uuid,
      'full_name': name,
      'email': email,
      'phone': phone,
      'profile_photo': profilePhoto,
      'role': role,
      'location': location,
      'city': city,
      'state': state,
      'latitude': latitude,
      'longitude': longitude,
      'is_verified': isVerified,
      'is_active': isActive,
      'last_login_at': lastLoginAt?.toIso8601String(),
      'created_at': createdAt?.toIso8601String(),
    };
  }

  User copyWith({
    String? id,
    String? uuid,
    String? name,
    String? email,
    String? phone,
    String? profilePhoto,
    String? role,
    String? location,
    String? city,
    String? state,
    double? latitude,
    double? longitude,
    bool? isVerified,
    bool? isActive,
  }) {
    return User(
      id: id ?? this.id,
      uuid: uuid ?? this.uuid,
      name: name ?? this.name,
      email: email ?? this.email,
      phone: phone ?? this.phone,
      profilePhoto: profilePhoto ?? this.profilePhoto,
      role: role ?? this.role,
      location: location ?? this.location,
      city: city ?? this.city,
      state: state ?? this.state,
      latitude: latitude ?? this.latitude,
      longitude: longitude ?? this.longitude,
      isVerified: isVerified ?? this.isVerified,
      isActive: isActive ?? this.isActive,
      lastLoginAt: lastLoginAt,
      createdAt: createdAt,
    );
  }
}
