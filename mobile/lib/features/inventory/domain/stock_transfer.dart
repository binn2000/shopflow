import '../../../l10n/app_localizations.dart';

/// Two-step transfer (ADR-018): in_transit → received | cancelled.
enum TransferStatus {
  inTransit('in_transit', 'In transit'),
  received('received', 'Received'),
  cancelled('cancelled', 'Cancelled');

  const TransferStatus(this.value, this.label);
  final String value;
  final String label;

  String localized(AppLocalizations l) => switch (this) {
    inTransit => l.transferStatusInTransit,
    received => l.transferStatusReceived,
    cancelled => l.transferStatusCancelled,
  };

  static TransferStatus parse(String v) =>
      values.firstWhere((s) => s.value == v, orElse: () => inTransit);
}

enum TransferDirection { all, incoming, outgoing }

class StoreRef {
  const StoreRef({required this.id, required this.name, required this.code});
  final int id;
  final String name;
  final String code;

  factory StoreRef.fromJson(Map<String, dynamic> json) => StoreRef(
    id: json['id'] as int,
    name: json['name'] as String,
    code: json['code'] as String,
  );
}

class TransferItem {
  const TransferItem({
    required this.variantId,
    required this.sku,
    required this.name,
    required this.quantitySent,
    this.quantityReceived,
  });

  final int variantId;
  final String sku;
  final String name;
  final int quantitySent;
  final int? quantityReceived;

  int? get shortage =>
      quantityReceived == null ? null : quantitySent - quantityReceived!;

  factory TransferItem.fromJson(Map<String, dynamic> json) {
    final variant = json['variant_name'] as String;
    final product = json['product_name'] as String? ?? '';
    return TransferItem(
      variantId: json['product_variant_id'] as int,
      sku: json['sku'] as String,
      name: variant == 'Default' ? product : '$product · $variant',
      quantitySent: json['quantity_sent'] as int,
      quantityReceived: json['quantity_received'] as int?,
    );
  }
}

class StockTransfer {
  const StockTransfer({
    required this.id,
    required this.code,
    required this.status,
    required this.from,
    required this.to,
    this.note,
    this.receiveNote,
    this.sentAt,
    this.sentBy,
    this.itemsCount = 0,
    this.items = const [],
  });

  final int id;
  final String code;
  final TransferStatus status;
  final StoreRef from;
  final StoreRef to;
  final String? note;
  final String? receiveNote;
  final DateTime? sentAt;
  final String? sentBy;
  final int itemsCount;
  final List<TransferItem> items;

  factory StockTransfer.fromJson(Map<String, dynamic> json) {
    final items = (json['items'] as List<dynamic>? ?? const [])
        .map((e) => TransferItem.fromJson(e as Map<String, dynamic>))
        .toList();
    final sentAt = json['sent_at'] as String?;
    return StockTransfer(
      id: json['id'] as int,
      code: json['code'] as String,
      status: TransferStatus.parse(json['status'] as String),
      from: StoreRef.fromJson(json['from_store'] as Map<String, dynamic>),
      to: StoreRef.fromJson(json['to_store'] as Map<String, dynamic>),
      note: json['note'] as String?,
      receiveNote: json['receive_note'] as String?,
      sentAt: sentAt == null ? null : DateTime.parse(sentAt).toLocal(),
      sentBy: (json['sent_by'] as Map<String, dynamic>?)?['name'] as String?,
      itemsCount: json['items_count'] as int? ?? items.length,
      items: items,
    );
  }
}

class TransferLine {
  const TransferLine(this.variantId, this.quantity);
  final int variantId;
  final int quantity;
}
