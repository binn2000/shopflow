import '../../customers/domain/customer.dart';
import '../../products/domain/product_variant.dart';
import 'pricing.dart';

/// One cart line per variant. Prices are VAT-inclusive VND (ADR-013/019).
class CartLine {
  const CartLine({
    required this.variantId,
    required this.productName,
    required this.variantName,
    required this.sku,
    required this.unitPrice,
    required this.vatRate,
    required this.quantity,
    this.trackInventory = true,
    this.discount,
  });

  factory CartLine.fromLookup(VariantLookup hit, {int quantity = 1}) =>
      CartLine(
        variantId: hit.variant.id,
        productName: hit.productName,
        variantName: hit.variant.name,
        sku: hit.variant.sku,
        unitPrice: hit.variant.price,
        vatRate: hit.vatRate,
        trackInventory: hit.trackInventory,
        quantity: quantity,
      );

  final int variantId;
  final String productName;
  final String variantName;
  final String sku;
  final int unitPrice;
  final int vatRate;
  final bool trackInventory;
  final int quantity;
  final Discount? discount;

  String get displayName =>
      variantName == 'Default' ? productName : '$productName · $variantName';

  CartLine copyWith({
    int? quantity,
    int? unitPrice,
    int? vatRate,
    Discount? discount,
    bool clearDiscount = false,
  }) => CartLine(
    variantId: variantId,
    productName: productName,
    variantName: variantName,
    sku: sku,
    unitPrice: unitPrice ?? this.unitPrice,
    vatRate: vatRate ?? this.vatRate,
    trackInventory: trackInventory,
    quantity: quantity ?? this.quantity,
    discount: clearDiscount ? null : (discount ?? this.discount),
  );

  /// The line as sent to the API: the server prices it (ADR-020).
  Map<String, dynamic> toSaleJson() => {
    'product_variant_id': variantId,
    'quantity': quantity,
    'discount': discount?.toJson(),
  };

  /// The line of an offline sale: the server cannot be asked, so the price and VAT the customer was shown go
  /// along and are kept (ADR-035).
  Map<String, dynamic> toOfflineJson() => {
    ...toSaleJson(),
    'unit_price': unitPrice,
    'vat_rate': vatRate,
  };

  PricingLine toPricingLine() => PricingLine(
    unitPrice: unitPrice,
    quantity: quantity,
    vatRate: vatRate,
    discount: discount,
  );
}

/// Manager approval for discounts above the cashier limit (one per sale).
class DiscountApprovalGrant {
  const DiscountApprovalGrant({
    required this.token,
    required this.approverName,
    required this.expiresAt,
  });
  final String token;
  final String approverName;
  final DateTime expiresAt;

  bool get isExpired => DateTime.now().isAfter(expiresAt);
}

/// Client-side cart. The server recalculates everything at checkout (TASK-017).
///
/// [saleKey] identifies this sale: it is the checkout Idempotency-Key (kept
/// for retries, so a resent request never charges twice) and manager approvals
/// are bound to it (ADR-020). A new sale gets a new key.
class Cart {
  const Cart({
    required this.saleKey,
    this.storeId,
    this.lines = const [],
    this.orderDiscount,
    this.customer,
    this.approval,
  });

  final String saleKey;
  final int? storeId;
  final List<CartLine> lines;
  final Discount? orderDiscount;
  final Customer? customer;
  final DiscountApprovalGrant? approval;

  bool get isEmpty => lines.isEmpty;

  /// Lines + order discount as sent to checkout and to the approval request
  /// (the server fingerprints exactly these to bind an approval to the sale).
  Map<String, dynamic> toSaleJson() => {
    'lines': [for (final l in lines) l.toSaleJson()],
    'order_discount': orderDiscount?.toJson(),
  };

  /// Who the sale is for. A customer the server does not know yet goes as name + phone.
  Map<String, dynamic> customerJson() {
    final c = customer;
    if (c == null || !c.isPending) return {'customer_id': c?.id};
    return {
      'customer_id': null,
      'new_customer': {'name': c.name, 'phone': c.phone},
    };
  }

  int get itemCount => lines.fold(0, (a, l) => a + l.quantity);

  PricingResult get pricing => const PricingCalculator().calculate([
    for (final l in lines) l.toPricingLine(),
  ], orderDiscount: orderDiscount);

  /// True when some discount is above [maxPercent] of its base (ADR-019):
  /// a line discount vs. the line gross, the order discount vs. the subtotal
  /// after line discounts.
  bool exceedsDiscountLimit(int maxPercent) {
    final p = pricing;
    for (var i = 0; i < lines.length; i++) {
      if (discountExceedsLimit(
        p.lines[i].lineDiscount,
        p.lines[i].gross,
        maxPercent,
      )) {
        return true;
      }
    }
    return discountExceedsLimit(p.orderDiscount, p.subtotal, maxPercent);
  }

  Cart copyWith({
    int? storeId,
    List<CartLine>? lines,
    Discount? orderDiscount,
    bool clearOrderDiscount = false,
    Customer? customer,
    bool clearCustomer = false,
    DiscountApprovalGrant? approval,
    bool clearApproval = false,
  }) => Cart(
    saleKey: saleKey,
    storeId: storeId ?? this.storeId,
    lines: lines ?? this.lines,
    orderDiscount: clearOrderDiscount
        ? null
        : (orderDiscount ?? this.orderDiscount),
    customer: clearCustomer ? null : (customer ?? this.customer),
    approval: clearApproval ? null : (approval ?? this.approval),
  );
}

/// GET /pos/config.
class PosConfig {
  const PosConfig({
    this.vatRates = const [0, 5, 8, 10],
    this.cashierMaxDiscountPercent = 10,
    this.canOverrideDiscount = false,
    this.offlineMaxHours = 72,
    this.offlineMaxOrders = 200,
  });

  final List<int> vatRates;
  final int cashierMaxDiscountPercent;
  final bool canOverrideDiscount;

  /// How long / how many sales a till may sell offline before it must sync (ADR-035).
  final int offlineMaxHours;
  final int offlineMaxOrders;

  Map<String, dynamic> toJson() => {
    'vat_rates': vatRates,
    'cashier_max_discount_percent': cashierMaxDiscountPercent,
    'can_override_discount': canOverrideDiscount,
    'offline_max_hours': offlineMaxHours,
    'offline_max_orders': offlineMaxOrders,
  };

  factory PosConfig.fromJson(Map<String, dynamic> json) => PosConfig(
    vatRates: (json['vat_rates'] as List<dynamic>).cast<int>(),
    cashierMaxDiscountPercent: json['cashier_max_discount_percent'] as int,
    canOverrideDiscount: json['can_override_discount'] as bool? ?? false,
    offlineMaxHours: json['offline_max_hours'] as int? ?? 72,
    offlineMaxOrders: json['offline_max_orders'] as int? ?? 200,
  );
}
