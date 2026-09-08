class PaginationResponse<T> {
  final List<T> data;
  final int currentPage;
  final int totalPages;
  final int totalItems;
  final int pageSize;
  final bool hasNext;
  final bool hasPrevious;

  PaginationResponse({
    required this.data,
    required this.currentPage,
    required this.totalPages,
    required this.totalItems,
    required this.pageSize,
    required this.hasNext,
    required this.hasPrevious,
  });

  factory PaginationResponse.fromJson(
    Map<String, dynamic> json,
    T Function(dynamic) fromJsonT,
  ) {
    final items = (json['items'] ?? json['results'] ?? <dynamic>[]) as List<dynamic>;
    final pagination = json['pagination'] is Map<String, dynamic>
        ? json['pagination'] as Map<String, dynamic>
        : <String, dynamic>{};
    return PaginationResponse(
      data: items.map((e) => fromJsonT(e)).toList(),
      currentPage: (pagination['current_page'] ?? json['current_page'] ?? 1) as int,
      totalPages: (pagination['total_pages'] ?? json['total_pages'] ?? 1) as int,
      totalItems: (pagination['total_items'] ?? pagination['count'] ?? json['count'] ?? 0) as int,
      pageSize: (pagination['per_page'] ?? pagination['page_size'] ?? json['page_size'] ?? 20) as int,
      hasNext: pagination['has_next'] ?? (json['next'] != null),
      hasPrevious: pagination['has_prev'] ?? (json['previous'] != null),
    );
  }
}
