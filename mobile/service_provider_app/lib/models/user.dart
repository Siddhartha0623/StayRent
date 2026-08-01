class User {
  final int id;
  final String email;
  final String firstName;
  final String lastName;
  final String phone;
  final String? profileImage;
  final String role;
  final bool isVerified;
  final bool isActive;
  final DateTime? dateJoined;
  final double averageRating;

  User({
    required this.id,
    required this.email,
    required this.firstName,
    required this.lastName,
    required this.phone,
    this.profileImage,
    this.role = 'service_provider',
    this.isVerified = false,
    this.isActive = true,
    this.dateJoined,
    this.averageRating = 0.0,
  });

  String get fullName => '$firstName $lastName';

  factory User.fromJson(Map<String, dynamic> json) {
    // Backend sends "full_name", split into firstName/lastName
    final fullName = json['full_name'] ?? json['name'] ?? '';
    final parts = fullName.split(' ');
    final firstName = parts.isNotEmpty ? parts.first : '';
    final lastName = parts.length > 1 ? parts.sublist(1).join(' ') : '';

    return User(
      id: json['id'] is int ? json['id'] : int.tryParse(json['id']?.toString() ?? '') ?? 0,
      email: json['email'] ?? '',
      firstName: json['first_name'] ?? firstName,
      lastName: json['last_name'] ?? lastName,
      phone: json['phone'] ?? '',
      profileImage: json['profile_photo'] ?? json['profile_image'],
      role: json['role'] ?? 'service_provider',
      isVerified: json['is_verified'] == 1 || json['is_verified'] == true,
      isActive: json['is_active'] == 1 || json['is_active'] == true,
      dateJoined: json['created_at'] != null
          ? DateTime.tryParse(json['created_at'])
          : null,
      averageRating: (json['average_rating'] ?? json['rating'] ?? 0.0) is num
          ? (json['average_rating'] ?? json['rating'] ?? 0.0).toDouble()
          : 0.0,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'email': email,
      'full_name': fullName,
      'first_name': firstName,
      'last_name': lastName,
      'phone': phone,
      'profile_photo': profileImage,
      'role': role,
      'is_verified': isVerified,
      'is_active': isActive,
      'created_at': dateJoined?.toIso8601String(),
    };
  }

  User copyWith({
    int? id,
    String? email,
    String? firstName,
    String? lastName,
    String? phone,
    String? profileImage,
    String? role,
    bool? isVerified,
    bool? isActive,
    double? averageRating,
  }) {
    return User(
      id: id ?? this.id,
      email: email ?? this.email,
      firstName: firstName ?? this.firstName,
      lastName: lastName ?? this.lastName,
      phone: phone ?? this.phone,
      profileImage: profileImage ?? this.profileImage,
      role: role ?? this.role,
      isVerified: isVerified ?? this.isVerified,
      isActive: isActive ?? this.isActive,
      dateJoined: dateJoined,
      averageRating: averageRating ?? this.averageRating,
    );
  }
}
