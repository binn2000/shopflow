/// Mirrors the API list shape: data = {items: [...], meta: {...}}.
class Paginated<T> {
  const Paginated({
    required this.items,
    required this.currentPage,
    required this.perPage,
    required this.total,
    required this.lastPage,
  });

  final List<T> items;
  final int currentPage;
  final int perPage;
  final int total;
  final int lastPage;

  bool get hasMore => currentPage < lastPage;

  factory Paginated.fromJson(
    Map<String, dynamic> json,
    T Function(Map<String, dynamic>) fromItem,
  ) {
    final meta = json['meta'] as Map<String, dynamic>;
    return Paginated(
      items: (json['items'] as List<dynamic>)
          .map((e) => fromItem(e as Map<String, dynamic>))
          .toList(),
      currentPage: meta['current_page'] as int,
      perPage: meta['per_page'] as int,
      total: meta['total'] as int,
      lastPage: meta['last_page'] as int,
    );
  }
}
