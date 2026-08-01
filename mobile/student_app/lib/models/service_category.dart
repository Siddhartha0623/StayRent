class ServiceCategory {
  final String id;
  final String name;
  final String? icon;
  final String? description;
  final int providerCount;

  ServiceCategory({
    required this.id,
    required this.name,
    this.icon,
    this.description,
    this.providerCount = 0,
  });

  factory ServiceCategory.fromJson(Map<String, dynamic> json) {
    return ServiceCategory(
      id: json['id']?.toString() ?? '',
      name: json['name'] ?? '',
      icon: json['icon'],
      description: json['description'],
      providerCount: json['provider_count'] ?? 0,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'name': name,
      'icon': icon,
      'description': description,
      'provider_count': providerCount,
    };
  }
}
