class PropertyImage {
  final String id;
  final String url;
  final String? alt;
  final bool isPrimary;
  final int sortOrder;

  PropertyImage({
    required this.id,
    required this.url,
    this.alt,
    this.isPrimary = false,
    this.sortOrder = 0,
  });

  factory PropertyImage.fromJson(Map<String, dynamic> json) {
    return PropertyImage(
      id: json['id']?.toString() ?? '',
      url: json['url'] ?? '',
      alt: json['alt'],
      isPrimary: json['is_primary'] ?? false,
      sortOrder: json['sort_order'] ?? 0,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'url': url,
      'alt': alt,
      'is_primary': isPrimary,
      'sort_order': sortOrder,
    };
  }
}
