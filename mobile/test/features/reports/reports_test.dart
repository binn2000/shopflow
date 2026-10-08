import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/dashboard/presentation/home_page.dart';
import 'package:mobile/features/reports/domain/report_repository.dart';
import 'package:mobile/features/reports/domain/reports.dart';
import 'package:mobile/features/reports/presentation/reports_controller.dart';
import 'package:mobile/features/reports/presentation/reports_page.dart';

import '../auth/fakes.dart';

Map<String, dynamic> _summary({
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
};

Map<String, dynamic> _sales({
  String from = '2026-10-02',
  String to = '2026-10-08',
}) => {
  'period': {'from': from, 'to': to, 'days': 7, 'timezone': 'Asia/Ho_Chi_Minh'},
  'summary': _summary(costMissing: 1),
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

Map<String, dynamic> _dashboard() => {
  'date': '2026-10-08',
  'timezone': 'Asia/Ho_Chi_Minh',
  'today': _summary(),
  'last_7_days': [
    {
      'date': '2026-10-08',
      'orders_count': 2,
      'revenue': 59800,
      'net_revenue': 55446,
    },
  ],
  'top_products_today': _sales()['top_products'],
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

Map<String, dynamic> _purchases() => {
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

Map<String, dynamic> _stock() => {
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

class _Reports implements ReportRepository {
  DateTime? lastFrom;
  DateTime? lastTo;

  @override
  Future<Dashboard> dashboard(int storeId) async =>
      Dashboard.fromJson(_dashboard());

  @override
  Future<SalesReport> sales(
    int storeId, {
    required DateTime from,
    required DateTime to,
  }) async {
    lastFrom = from;
    lastTo = to;
    return SalesReport.fromJson(_sales());
  }

  @override
  Future<PurchaseReport> purchases(
    int storeId, {
    required DateTime from,
    required DateTime to,
  }) async => PurchaseReport.fromJson(_purchases());

  @override
  Future<StockReport> stock(int storeId) async =>
      StockReport.fromJson(_stock());
}

const _store = UserStore(id: 1, name: 'Main', code: 'MAIN');

Future<_Reports> _pumpHome(WidgetTester tester, Set<String> permissions) async {
  tester.view.physicalSize = const Size(900, 1600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final repo = _Reports();
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        reportRepositoryProvider.overrideWithValue(repo),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: User(
              id: 1,
              name: 'Minh',
              email: 'm@x',
              permissions: permissions,
              stores: const [_store],
            ),
          ),
        ),
      ],
      child: const MaterialApp(home: HomePage()),
    ),
  );
  await tester.pumpAndSettle();
  return repo;
}

Future<_Reports> _pumpReports(WidgetTester tester) async {
  tester.view.physicalSize = const Size(900, 1600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final repo = _Reports();
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        reportRepositoryProvider.overrideWithValue(repo),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: const User(
              id: 1,
              name: 'Minh',
              email: 'm@x',
              permissions: {'reports.view'},
              stores: [_store],
            ),
          ),
        ),
      ],
      child: const MaterialApp(home: ReportsPage()),
    ),
  );
  await tester.pumpAndSettle();
  return repo;
}

void main() {
  test('Dashboard and report payloads parse', () {
    final d = Dashboard.fromJson(_dashboard());
    expect(d.today.revenue, 59800);
    expect(d.today.averageOrderValue, 29900);
    expect(d.stock.valueAtCost, 1365000);

    final s = SalesReport.fromJson(_sales());
    expect(s.topProducts.first.name, 'Coca-Cola · Can 330ml');
    expect(s.topProducts.last.name, 'Milk');
    expect(s.summary.costMissingLines, 1);
    expect(s.byCashier.single.name, 'An');
  });

  testWidgets('managers see today on the home page and can open reports', (
    tester,
  ) async {
    await _pumpHome(tester, {'reports.view'});

    expect(find.byKey(const Key('dashboard-card')), findsOneWidget);
    expect(find.text('59.800 ₫'), findsOneWidget);
    expect(find.text('2 orders · average 29.900 ₫'), findsOneWidget);
    expect(find.text('1 low stock'), findsOneWidget);
    expect(find.text('1 deliveries waiting'), findsOneWidget);
    expect(find.text('Reports'), findsOneWidget);
  });

  testWidgets('users without reports.view see no sales figures', (
    tester,
  ) async {
    await _pumpHome(tester, {'orders.create'});

    expect(find.byKey(const Key('dashboard-card')), findsNothing);
    expect(find.text('Reports'), findsNothing);
    expect(find.text('Point of sale'), findsOneWidget);
  });

  testWidgets(
    'sales tab covers the last 7 days by default and shows the figures',
    (tester) async {
      final repo = await _pumpReports(tester);

      final today = DateTime.now();
      final expectedTo = DateTime(today.year, today.month, today.day);
      expect(repo.lastTo, expectedTo);
      expect(repo.lastFrom, expectedTo.subtract(const Duration(days: 6)));

      expect(find.text('59.800 ₫'), findsWidgets);
      expect(find.text('34.800 ₫'), findsOneWidget); // Coca-Cola revenue
      expect(find.text('Coca-Cola · Can 330ml'), findsOneWidget);
      expect(find.text('An'), findsOneWidget);
      expect(find.text('Cash'), findsOneWidget);
      expect(
        find.textContaining('lines were sold before a cost price was set'),
        findsOneWidget,
      );
    },
  );

  testWidgets('purchases and stock tabs show their own figures', (
    tester,
  ) async {
    await _pumpReports(tester);

    await tester.tap(find.text('Purchases'));
    await tester.pumpAndSettle();
    expect(find.text('28.000 ₫'), findsWidgets);
    expect(find.text('42.000 ₫'), findsOneWidget); // still expected
    expect(find.text('Coca-Cola VN'), findsOneWidget);

    await tester.tap(find.text('Stock'));
    await tester.pumpAndSettle();
    expect(find.text('1.365.000 ₫'), findsOneWidget);
    expect(find.text('Milk'), findsOneWidget);
    expect(find.text('4 / 10'), findsOneWidget);
    expect(
      find.textContaining('products in stock have no cost price'),
      findsOneWidget,
    );
    // The date range does not apply to stock.
    expect(
      tester
          .widget<OutlinedButton>(find.byKey(const Key('report-range')))
          .onPressed,
      isNull,
    );
  });
}
