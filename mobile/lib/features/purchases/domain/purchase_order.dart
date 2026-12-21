import '../../../l10n/app_localizations.dart';
import 'payables.dart';

/// Purchase orders and goods receipts (ADR-021). Money is integer VND.
enum PurchaseOrderStatus {
  draft('draft', 'Draft'),
  ordered('ordered', 'Ordered'),
  partiallyReceived('partially_received', 'Partially received'),
  received('received', 'Received'),
  cancelled('cancelled', 'Cancelled'),
  closed('closed', 'Closed');

  const PurchaseOrderStatus(this.value, this.label);
  final String value;
  final String label;

  bool get canReceive => this == ordered || this == partiallyReceived;

  String localized(AppLocalizations l) => switch (this) {
    draft => l.poStatusDraft,
    ordered => l.poStatusOrdered,
    partiallyReceived => l.poStatusPartiallyReceived,
    received => l.poStatusReceived,
    cancelled => l.poStatusCancelled,
    closed => l.poStatusClosed,
  };

  static PurchaseOrderStatus parse(String v) =>
      values.firstWhere((s) => s.value == v, orElse: () => draft);
}

class PurchaseOrderItem {
  const PurchaseOrderItem({
    required this.variantId,
    required this.sku,
    required this.name,
    required this.quantityOrdered,
    required this.quantityReceived,
    required this.remaining,
    required this.unitCost,
    this.quantityReturned = 0,
    this.returnable = 0,
  });

  final int variantId;
  final String sku;
  final String name;
  final int quantityOrdered;
  final int quantityReceived;
  final int remaining;
  final int unitCost;

  /// Units already sent back to the supplier, and units that still can be.
  final int quantityReturned;
  final int returnable;

  factory PurchaseOrderItem.fromJson(Map<String, dynamic> j) {
    final product = j['product_name'] as String?;
    final variant = j['variant_name'] as String;
    return PurchaseOrderItem(
      variantId: j['product_variant_id'] as int,
      sku: j['sku'] as String,
      name: variant == 'Default' || product == null
          ? (product ?? variant)
          : '$product · $variant',
      quantityOrdered: j['quantity_ordered'] as int,
      quantityReceived: j['quantity_received'] as int,
      remaining: j['remaining'] as int,
      unitCost: j['unit_cost'] as int,
      quantityReturned: j['quantity_returned'] as int? ?? 0,
      returnable: j['returnable'] as int? ?? 0,
    );
  }
}

class GoodsReceipt {
  const GoodsReceipt({
    required this.code,
    required this.total,
    required this.createdAt,
    this.receivedBy,
  });

  final String code;
  final int total;
  final DateTime createdAt;
  final String? receivedBy;

  factory GoodsReceipt.fromJson(Map<String, dynamic> j) => GoodsReceipt(
    code: j['code'] as String,
    total: j['total'] as int,
    createdAt: DateTime.parse(j['created_at'] as String).toLocal(),
    receivedBy: (j['received_by'] as Map<String, dynamic>?)?['name'] as String?,
  );
}

class PurchaseOrder {
  const PurchaseOrder({
    required this.id,
    required this.code,
    required this.status,
    required this.storeId,
    required this.supplierId,
    required this.supplierName,
    required this.total,
    this.expectedAt,
    this.note,
    this.statusReason,
    this.itemsCount,
    this.items = const [],
    this.receipts = const [],
    this.supplierReturns = const [],
  });

  final int id;
  final String code;
  final PurchaseOrderStatus status;
  final int storeId;
  final int supplierId;
  final String supplierName;
  final int total;
  final String? expectedAt; // Y-m-d
  final String? note;
  final String? statusReason;
  final int? itemsCount;
  final List<PurchaseOrderItem> items;
  final List<GoodsReceipt> receipts;
  final List<SupplierReturn> supplierReturns;

  /// Whether received goods can still be sent back.
  bool get hasReturnable => items.any((i) => i.returnable > 0);

  factory PurchaseOrder.fromJson(Map<String, dynamic> j) => PurchaseOrder(
    id: j['id'] as int,
    code: j['code'] as String,
    status: PurchaseOrderStatus.parse(j['status'] as String),
    storeId: (j['store'] as Map<String, dynamic>)['id'] as int,
    supplierId: (j['supplier'] as Map<String, dynamic>)['id'] as int,
    supplierName: (j['supplier'] as Map<String, dynamic>)['name'] as String,
    total: j['total'] as int,
    expectedAt: j['expected_at'] as String?,
    note: j['note'] as String?,
    statusReason: j['status_reason'] as String?,
    itemsCount: j['items_count'] as int?,
    items: [
      for (final i in (j['items'] as List<dynamic>? ?? const []))
        PurchaseOrderItem.fromJson(i as Map<String, dynamic>),
    ],
    receipts: [
      for (final r in (j['receipts'] as List<dynamic>? ?? const []))
        GoodsReceipt.fromJson(r as Map<String, dynamic>),
    ],
    supplierReturns: [
      for (final r in (j['supplier_returns'] as List<dynamic>? ?? const []))
        SupplierReturn.fromJson(r as Map<String, dynamic>),
    ],
  );
}

/// A line of a new purchase order.
class PurchaseLineInput {
  const PurchaseLineInput(this.variantId, this.quantity, this.unitCost);
  final int variantId;
  final int quantity;
  final int unitCost;

  Map<String, dynamic> toJson() => {
    'product_variant_id': variantId,
    'quantity': quantity,
    'unit_cost': unitCost,
  };
}

/// A line delivered now; [unitCost] null = the price on the order.
class ReceiveLineInput {
  const ReceiveLineInput(this.variantId, this.quantity, {this.unitCost});
  final int variantId;
  final int quantity;
  final int? unitCost;

  Map<String, dynamic> toJson() => {
    'product_variant_id': variantId,
    'quantity': quantity,
    'unit_cost': ?unitCost,
  };
}
