/// Dashboard and report payloads (ADR-022). Money is integer VND; the server computes everything.
class SalesSummary {
  const SalesSummary({
    required this.ordersCount,
    required this.unitsSold,
    required this.revenue,
    required this.vat,
    required this.netRevenue,
    required this.discounts,
    this.deliveryFees = 0,
    required this.averageOrderValue,
    required this.grossProfit,
    required this.costMissingLines,
    required this.cancelledCount,
    required this.cancelledAmount,
    this.returnsCount = 0,
    this.returnsAmount = 0,
    int? revenueAfterReturns,
    int? grossProfitAfterReturns,
  }) : revenueAfterReturns = revenueAfterReturns ?? revenue,
       grossProfitAfterReturns = grossProfitAfterReturns ?? grossProfit;

  final int ordersCount;
  final int unitsSold;
  final int revenue;
  final int vat;
  final int netRevenue;
  final int discounts;

  /// Web order delivery fees; not part of revenue.
  final int deliveryFees;
  final int averageOrderValue;
  final int grossProfit;
  final int costMissingLines;
  final int cancelledCount;
  final int cancelledAmount;

  /// Customer returns (ADR-027) are reported on their own day; the figures above stay what the till took.
  final int returnsCount;
  final int returnsAmount;
  final int revenueAfterReturns;
  final int grossProfitAfterReturns;

  factory SalesSummary.fromJson(Map<String, dynamic> j) => SalesSummary(
    ordersCount: j['orders_count'] as int,
    unitsSold: j['units_sold'] as int,
    revenue: j['revenue'] as int,
    vat: j['vat'] as int,
    netRevenue: j['net_revenue'] as int,
    discounts: j['discounts'] as int,
    deliveryFees: j['delivery_fees'] as int? ?? 0,
    averageOrderValue: j['average_order_value'] as int,
    grossProfit: j['gross_profit'] as int,
    costMissingLines: j['cost_missing_lines'] as int,
    cancelledCount: j['cancelled_count'] as int,
    cancelledAmount: j['cancelled_amount'] as int,
    returnsCount: j['returns_count'] as int? ?? 0,
    returnsAmount: j['returns_amount'] as int? ?? 0,
    revenueAfterReturns: j['revenue_after_returns'] as int?,
    grossProfitAfterReturns: j['gross_profit_after_returns'] as int?,
  );
}

class DayTotal {
  const DayTotal({
    required this.date,
    required this.ordersCount,
    required this.revenue,
    this.returnsAmount = 0,
    int? revenueAfterReturns,
  }) : revenueAfterReturns = revenueAfterReturns ?? revenue;
  final String date; // Y-m-d
  final int ordersCount;
  final int revenue;

  /// Refunds made that day for returned items (ADR-027) and what is left of the day's takings.
  final int returnsAmount;
  final int revenueAfterReturns;

  factory DayTotal.fromJson(Map<String, dynamic> j) => DayTotal(
    date: j['date'] as String,
    ordersCount: j['orders_count'] as int,
    revenue: j['revenue'] as int,
    returnsAmount: j['returns_amount'] as int? ?? 0,
    revenueAfterReturns: j['revenue_after_returns'] as int?,
  );
}

class ProductTotal {
  const ProductTotal({
    required this.name,
    required this.sku,
    required this.quantity,
    required this.revenue,
    required this.grossProfit,
  });

  final String name;
  final String sku;
  final int quantity;
  final int revenue;
  final int grossProfit;

  factory ProductTotal.fromJson(Map<String, dynamic> j) {
    final variant = j['variant_name'] as String;
    final product = j['product_name'] as String;
    return ProductTotal(
      name: variant == 'Default' ? product : '$product · $variant',
      sku: j['sku'] as String,
      quantity: j['quantity'] as int,
      revenue: j['revenue'] as int,
      grossProfit: j['gross_profit'] as int,
    );
  }
}

class CashierTotal {
  const CashierTotal({
    required this.name,
    required this.ordersCount,
    required this.revenue,
  });
  final String name;
  final int ordersCount;
  final int revenue;

  factory CashierTotal.fromJson(Map<String, dynamic> j) => CashierTotal(
    name: (j['cashier'] as Map<String, dynamic>)['name'] as String,
    ordersCount: j['orders_count'] as int,
    revenue: j['revenue'] as int,
  );
}

class PaymentTotal {
  const PaymentTotal({
    required this.method,
    required this.count,
    required this.amount,
  });
  final String method;
  final int count;
  final int amount;

  factory PaymentTotal.fromJson(Map<String, dynamic> j) => PaymentTotal(
    method: j['method'] as String,
    count: j['count'] as int,
    amount: j['amount'] as int,
  );
}

class SalesReport {
  const SalesReport({
    required this.from,
    required this.to,
    required this.summary,
    required this.byDay,
    required this.topProducts,
    required this.byCashier,
    required this.payments,
  });

  final String from;
  final String to;
  final SalesSummary summary;
  final List<DayTotal> byDay;
  final List<ProductTotal> topProducts;
  final List<CashierTotal> byCashier;
  final List<PaymentTotal> payments;

  factory SalesReport.fromJson(Map<String, dynamic> j) {
    final period = j['period'] as Map<String, dynamic>;
    return SalesReport(
      from: period['from'] as String,
      to: period['to'] as String,
      summary: SalesSummary.fromJson(j['summary'] as Map<String, dynamic>),
      byDay: [
        for (final d in j['by_day'] as List<dynamic>)
          DayTotal.fromJson(d as Map<String, dynamic>),
      ],
      topProducts: [
        for (final p in j['top_products'] as List<dynamic>)
          ProductTotal.fromJson(p as Map<String, dynamic>),
      ],
      byCashier: [
        for (final c in j['by_cashier'] as List<dynamic>)
          CashierTotal.fromJson(c as Map<String, dynamic>),
      ],
      payments: [
        for (final p in j['payments'] as List<dynamic>)
          PaymentTotal.fromJson(p as Map<String, dynamic>),
      ],
    );
  }
}

class PurchaseSummary {
  const PurchaseSummary({
    required this.receiptsCount,
    required this.receivedTotal,
    required this.openOrdersCount,
    required this.outstandingAmount,
  });

  final int receiptsCount;
  final int receivedTotal;
  final int openOrdersCount;
  final int outstandingAmount;

  factory PurchaseSummary.fromJson(Map<String, dynamic> j) => PurchaseSummary(
    receiptsCount: j['receipts_count'] as int,
    receivedTotal: j['received_total'] as int,
    openOrdersCount: j['open_orders_count'] as int,
    outstandingAmount: j['outstanding_amount'] as int,
  );
}

class SupplierTotal {
  const SupplierTotal({
    required this.name,
    required this.receiptsCount,
    required this.total,
  });
  final String name;
  final int receiptsCount;
  final int total;

  factory SupplierTotal.fromJson(Map<String, dynamic> j) => SupplierTotal(
    name: (j['supplier'] as Map<String, dynamic>)['name'] as String,
    receiptsCount: j['receipts_count'] as int,
    total: j['total'] as int,
  );
}

class PurchaseReport {
  const PurchaseReport({required this.summary, required this.bySupplier});
  final PurchaseSummary summary;
  final List<SupplierTotal> bySupplier;

  factory PurchaseReport.fromJson(Map<String, dynamic> j) => PurchaseReport(
    summary: PurchaseSummary.fromJson(j['summary'] as Map<String, dynamic>),
    bySupplier: [
      for (final s in j['by_supplier'] as List<dynamic>)
        SupplierTotal.fromJson(s as Map<String, dynamic>),
    ],
  );
}

class StockSummary {
  const StockSummary({
    required this.variantsCount,
    required this.units,
    required this.valueAtCost,
    required this.outOfStockCount,
    required this.lowStockCount,
    required this.costMissingCount,
  });

  final int variantsCount;
  final int units;
  final int valueAtCost;
  final int outOfStockCount;
  final int lowStockCount;
  final int costMissingCount;

  factory StockSummary.fromJson(Map<String, dynamic> j) => StockSummary(
    variantsCount: j['variants_count'] as int,
    units: j['units'] as int,
    valueAtCost: j['value_at_cost'] as int,
    outOfStockCount: j['out_of_stock_count'] as int,
    lowStockCount: j['low_stock_count'] as int,
    costMissingCount: j['cost_missing_count'] as int,
  );
}

class LowStockItem {
  const LowStockItem({
    required this.name,
    required this.sku,
    required this.quantity,
    required this.threshold,
  });

  final String name;
  final String sku;
  final int quantity;
  final int threshold;

  factory LowStockItem.fromJson(Map<String, dynamic> j) {
    final variant = j['variant_name'] as String;
    final product = j['product_name'] as String;
    return LowStockItem(
      name: variant == 'Default' ? product : '$product · $variant',
      sku: j['sku'] as String,
      quantity: j['quantity'] as int,
      threshold: j['low_stock_threshold'] as int,
    );
  }
}

class StockReport {
  const StockReport({required this.summary, required this.lowStock});
  final StockSummary summary;
  final List<LowStockItem> lowStock;

  factory StockReport.fromJson(Map<String, dynamic> j) => StockReport(
    summary: StockSummary.fromJson(j['summary'] as Map<String, dynamic>),
    lowStock: [
      for (final i in j['low_stock'] as List<dynamic>)
        LowStockItem.fromJson(i as Map<String, dynamic>),
    ],
  );
}

class Dashboard {
  const Dashboard({
    required this.date,
    required this.today,
    required this.last7Days,
    required this.topProductsToday,
    required this.stock,
    required this.openPurchaseOrders,
  });

  final String date;
  final SalesSummary today;
  final List<DayTotal> last7Days;
  final List<ProductTotal> topProductsToday;
  final StockSummary stock;
  final int openPurchaseOrders;

  factory Dashboard.fromJson(Map<String, dynamic> j) => Dashboard(
    date: j['date'] as String,
    today: SalesSummary.fromJson(j['today'] as Map<String, dynamic>),
    last7Days: [
      for (final d in j['last_7_days'] as List<dynamic>)
        DayTotal.fromJson(d as Map<String, dynamic>),
    ],
    topProductsToday: [
      for (final p in j['top_products_today'] as List<dynamic>)
        ProductTotal.fromJson(p as Map<String, dynamic>),
    ],
    stock: StockSummary.fromJson(j['stock'] as Map<String, dynamic>),
    openPurchaseOrders: j['open_purchase_orders'] as int,
  );
}
