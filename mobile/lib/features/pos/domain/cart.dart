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
    Discount? discount,
    bool clearDiscount = false,
  }) => CartLine(
    variantId: variantId,
    productName: productName,
    variantName: variantName,
    sku: sku,
    unitPrice: unitPrice,
    vatRate: vatRate,
    trackInventory: trackInventory,
    quantity: quantity ?? this.quantity,
    discount: clearDiscount ? null : (discount ?? this.discount),
  );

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
class Cart {
  const Cart({
    this.storeId,
    this.lines = const [],
    this.orderDiscount,
    this.customer,
    this.approval,
  });

  final int? storeId;
  final List<CartLine> lines;
  final Discount? orderDiscount;
  final Customer? customer;
  final DiscountApprovalGrant? approval;

  bool get isEmpty => lines.isEmpty;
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
  });

  final List<int> vatRates;
  final int cashierMaxDiscountPercent;
  final bool canOverrideDiscount;

  factory PosConfig.fromJson(Map<String, dynamic> json) => PosConfig(
    vatRates: (json['vat_rates'] as List<dynamic>).cast<int>(),
    cashierMaxDiscountPercent: json['cashier_max_discount_percent'] as int,
    canOverrideDiscount: json['can_override_discount'] as bool? ?? false,
  );
}
