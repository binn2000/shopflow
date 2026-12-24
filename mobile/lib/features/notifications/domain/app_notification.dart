/// An in-app notification (TASK-025). The same shape arrives from the API list and
/// from the live `notification.created` event (which has no read/created fields yet).
class AppNotification {
  const AppNotification({
    required this.id,
    required this.kind,
    required this.title,
    required this.body,
    required this.data,
    required this.createdAt,
    this.readAt,
  });

  final String id;

  /// Stable event kind, e.g. `low_stock`, `purchase_order_received`, `stock_adjusted`.
  final String kind;
  final String title;
  final String body;

  /// Ids for navigation (store_id, order_id, purchase_order_id, export_id, …).
  final Map<String, dynamic> data;
  final DateTime createdAt;
  final DateTime? readAt;

  bool get isRead => readAt != null;

  factory AppNotification.fromJson(Map<String, dynamic> j) => AppNotification(
    id: j['id'] as String,
    kind: (j['kind'] ?? j['type'] ?? 'unknown') as String,
    title: (j['title'] ?? '') as String,
    body: (j['body'] ?? '') as String,
    data: (j['data'] as Map<String, dynamic>?) ?? const {},
    createdAt: j['created_at'] == null
        ? DateTime.now()
        : DateTime.parse(j['created_at'] as String).toLocal(),
    readAt: j['read_at'] == null
        ? null
        : DateTime.parse(j['read_at'] as String).toLocal(),
  );

  AppNotification markedRead() => AppNotification(
    id: id,
    kind: kind,
    title: title,
    body: body,
    data: data,
    createdAt: createdAt,
    readAt: readAt ?? DateTime.now(),
  );

  /// Where tapping the notification leads, or null when there is no screen for it.
  String? get route {
    int? id(String key) => data[key] as int?;
    final store = id('store_id');
    return switch (kind) {
      'low_stock' => '/inventory',
      'online_order' ||
      'online_order_overdue' ||
      'payment_unmatched' => '/online-orders',
      'cash_difference' when store != null && id('cash_shift_id') != null =>
        '/cash/$store/${id('cash_shift_id')}',
      'order_cancelled' || 'order_needs_review'
          when store != null && id('order_id') != null =>
        '/orders/$store/${id('order_id')}',
      'goods_received' when store != null && id('purchase_order_id') != null =>
        '/purchase-orders/$store/${id('purchase_order_id')}',
      'purchase_order_placed' || 'purchase_order_received'
          when store != null && id('purchase_order_id') != null =>
        '/purchase-orders/$store/${id('purchase_order_id')}',
      'stock_adjusted' => '/inventory',
      'stock_transfer_sent' ||
      'stock_transfer_received' ||
      'stock_transfer_shortage'
          when store != null && id('transfer_id') != null =>
        '/transfers/$store/${id('transfer_id')}',
      'supplier_returned'
          when store != null && id('purchase_order_id') != null =>
        '/purchase-orders/$store/${id('purchase_order_id')}',
      'supplier_paid' when id('supplier_id') != null =>
        '/payables/${id('supplier_id')}',
      'order_returned' when store != null && id('order_id') != null =>
        '/orders/$store/${id('order_id')}',
      'export_ready' => '/exports',
      _ => null,
    };
  }
}
