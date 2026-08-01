class ServiceCategory {
  final int id;
  final String name;
  final String slug;
  final String? icon;
  final String? description;
  final double commissionRate;

  ServiceCategory({
    required this.id,
    required this.name,
    required this.slug,
    this.icon,
    this.description,
    this.commissionRate = 0.10,
  });

  factory ServiceCategory.fromJson(Map<String, dynamic> json) {
    return ServiceCategory(
      id: json['id'] ?? 0,
      name: json['name'] ?? '',
      slug: json['slug'] ?? '',
      icon: json['icon'],
      description: json['description'],
      commissionRate: (json['commission_rate'] ?? 0.10).toDouble(),
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'name': name,
      'slug': slug,
      'icon': icon,
      'description': description,
      'commission_rate': commissionRate,
    };
  }

  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      other is ServiceCategory && runtimeType == other.runtimeType && id == other.id;

  @override
  int get hashCode => id.hashCode;
}
