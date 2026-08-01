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
    final results = json['results'] as List<dynamic>? ?? [];
    return PaginationResponse(
      data: results.map((e) => fromJsonT(e)).toList(),
      currentPage: json['current_page'] ?? 1,
      totalPages: json['total_pages'] ?? 1,
      totalItems: json['count'] ?? 0,
      pageSize: json['page_size'] ?? 20,
      hasNext: json['next'] != null,
      hasPrevious: json['previous'] != null,
    );
  }
}
