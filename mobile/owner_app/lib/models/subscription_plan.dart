class SubscriptionPlan {
  final int id;
  final String name;
  final String description;
  final double price;
  final int durationDays;
  final int maxProperties;
  final List<String> features;
  final bool isActive;

  SubscriptionPlan({
    required this.id,
    required this.name,
    required this.description,
    required this.price,
    required this.durationDays,
    required this.maxProperties,
    this.features = const [],
    this.isActive = true,
  });

  factory SubscriptionPlan.fromJson(Map<String, dynamic> json) {
    return SubscriptionPlan(
      id: json['id'] ?? 0,
      name: json['name'] ?? '',
      description: json['description'] ?? '',
      price: double.tryParse(json['price'].toString()) ?? 0,
      durationDays: json['duration_days'] ?? 30,
      maxProperties: json['max_properties'] ?? 1,
      features: (json['features'] as List<dynamic>?)
          ?.map((e) => e.toString())
          .toList() ?? [],
      isActive: json['is_active'] == 1 || json['is_active'] == true,
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'name': name,
    'description': description,
    'price': price,
    'duration_days': durationDays,
    'max_properties': maxProperties,
    'features': features,
  };

  String get durationLabel => durationDays >= 30
      ? '${(durationDays / 30).floor()} month${durationDays > 30 ? 's' : ''}'
      : '$durationDays days';
}
