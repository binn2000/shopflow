import 'package:mobile/features/reports/domain/report_repository.dart';
import 'package:mobile/features/reports/domain/reports.dart';

/// Shared report payloads (the shapes the API returns) and a fake repository.
Map<String, dynamic> summaryJson({
  int orders = 2,
  int revenue = 59800,
  int profit = 19446,
  int costMissing = 0,
}) => {
  'orders_count': orders,
  'units_sold': 4,
  'revenue': revenue,
  'vat': 4354,
  'net_revenue': revenue - 4354,
  'discounts': 1200,
  'average_order_value': orders == 0 ? 0 : revenue ~/ orders,
  'cost': 36000,
  'gross_profit': profit,
  'cost_missing_lines': costMissing,
  'cancelled_count': 1,
  'cancelled_amount': 75000,
  'returns_count': 1,
  'returns_amount': 12000,
  'returns_vat': 1091,
  'returned_cost': 7000,
  'revenue_after_returns': revenue - 12000,
  'gross_profit_after_returns': profit - 10909 + 7000,
};

Map<String, dynamic> salesJson({
  String from = '2026-10-02',
  String to = '2026-10-08',
}) => {
  'period': {'from': from, 'to': to, 'days': 7, 'timezone': 'Asia/Ho_Chi_Minh'},
  'summary': summaryJson(costMissing: 1),
  'by_day': [
    {'date': from, 'orders_count': 0, 'revenue': 0, 'net_revenue': 0},
    {'date': to, 'orders_count': 2, 'revenue': 59800, 'net_revenue': 55446},
  ],
  'top_products': [
    {
      'product_variant_id': 1,
      'product_name': 'Coca-Cola',
      'variant_name': 'Can 330ml',
      'sku': 'COKE-330',
      'quantity': 3,
      'revenue': 34800,
      'gross_profit': 10636,
    },
    {
      'product_variant_id': 2,
      'product_name': 'Milk',
      'variant_name': 'Default',
      'sku': 'MILK',
      'quantity': 1,
      'revenue': 25000,
      'gross_profit': 8810,
    },
  ],
  'by_cashier': [
    {
      'cashier': {'id': 3, 'name': 'An'},
      'orders_count': 2,
      'revenue': 59800,
    },
  ],
  'payments': [
    {'method': 'cash', 'count': 2, 'amount': 59800},
  ],
};

Map<String, dynamic> dashboardJson() => {
  'date': '2026-10-08',
  'timezone': 'Asia/Ho_Chi_Minh',
  'today': summaryJson(),
  'last_7_days': [
    {
      'date': '2026-10-08',
      'orders_count': 2,
      'revenue': 59800,
      'net_revenue': 55446,
    },
  ],
  'top_products_today': salesJson()['top_products'],
  'stock': {
    'variants_count': 2,
    'units': 195,
    'value_at_cost': 1365000,
    'out_of_stock_count': 0,
    'low_stock_count': 1,
    'cost_missing_count': 0,
  },
  'open_purchase_orders': 1,
};

Map<String, dynamic> purchasesJson() => {
  'period': {
    'from': '2026-10-02',
    'to': '2026-10-08',
    'days': 7,
    'timezone': 'Asia/Ho_Chi_Minh',
  },
  'summary': {
    'receipts_count': 1,
    'received_total': 28000,
    'open_orders_count': 1,
    'outstanding_amount': 42000,
  },
  'by_supplier': [
    {
      'supplier': {'id': 9, 'name': 'Coca-Cola VN'},
      'receipts_count': 1,
      'total': 28000,
    },
  ],
};

Map<String, dynamic> stockJson() => {
  'summary': {
    'variants_count': 2,
    'units': 195,
    'value_at_cost': 1365000,
    'out_of_stock_count': 0,
    'low_stock_count': 1,
    'cost_missing_count': 1,
  },
  'low_stock': [
    {
      'product_variant_id': 2,
      'product_name': 'Milk',
      'variant_name': 'Default',
      'sku': 'MILK',
      'quantity': 4,
      'low_stock_threshold': 10,
    },
  ],
};

class FakeReports implements ReportRepository {
  DateTime? lastFrom;
  DateTime? lastTo;

  int dashboardCalls = 0;
  int? lastDashboardStore;

  @override
  Future<Dashboard> dashboard(int storeId) async {
    dashboardCalls++;
    lastDashboardStore = storeId;
    return Dashboard.fromJson(dashboardJson());
  }

  @override
  Future<SalesReport> sales(
    int storeId, {
    required DateTime from,
    required DateTime to,
  }) async {
    lastFrom = from;
    lastTo = to;
    return SalesReport.fromJson(salesJson());
  }

  @override
  Future<PurchaseReport> purchases(
    int storeId, {
    required DateTime from,
    required DateTime to,
  }) async => PurchaseReport.fromJson(purchasesJson());

  @override
  Future<StockReport> stock(int storeId) async =>
      StockReport.fromJson(stockJson());
}
