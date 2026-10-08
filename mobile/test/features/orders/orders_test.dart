import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/orders/domain/order.dart';
import 'package:mobile/features/orders/domain/order_repository.dart';
import 'package:mobile/features/orders/presentation/order_detail_page.dart';
import 'package:mobile/features/orders/presentation/orders_controller.dart';
import 'package:mobile/features/orders/presentation/orders_page.dart';

import '../auth/fakes.dart';

Map<String, dynamic> _orderJson({String status = 'completed'}) => {
  'id': 5,
  'code': 'ORD-000005',
  'status': status,
  'store': {'id': 1, 'name': 'Main', 'code': 'MAIN'},
  'customer': {
    'id': 7,
    'code': 'CUS-000007',
    'name': 'Nguyễn Văn An',
    'phone': '0912345678',
  },
  'cashier': {'id': 3, 'name': 'Cashier'},
  'gross_total': 32000,
  'line_discount_total': 0,
  'subtotal': 32000,
  'order_discount_input': null,
  'order_discount': 0,
  'total': 32000,
  'vat_total': 2043,
  'vat_by_rate': {'5': 952, '10': 1091},
  'paid_total': 32000,
  'change_due': 18000,
  'note': null,
  'cancelled_at': null,
  'cancel_reason': status == 'cancelled' ? 'Wrong item' : null,
  'items': [
    {
      'product_variant_id': 1,
      'product_name': 'Coca-Cola',
      'variant_name': 'Can 330ml',
      'sku': 'COKE-330',
      'unit_price': 12000,
      'vat_rate': 10,
      'quantity': 1,
      'gross': 12000,
      'discount_input': null,
      'line_discount': 0,
      'order_discount_share': 0,
      'total': 12000,
      'vat': 1091,
    },
  ],
  'payments': [
    {
      'id': 1,
      'method': 'cash',
      'amount': 32000,
      'tendered': 50000,
      'change': 18000,
      'reference': null,
      'status': status == 'cancelled' ? 'refunded' : 'paid',
      'refunded_at': null,
    },
  ],
  'created_at': '2026-10-08T09:30:00+07:00',
};

class _Orders implements OrderRepository {
  Order order = Order.fromJson(_orderJson());
  String? lastQuery;
  String? cancelReason;

  @override
  Future<Paginated<Order>> list(
    int storeId, {
    String? query,
    OrderStatus? status,
    int page = 1,
  }) async {
    lastQuery = query;
    final items =
        (query == null || query.isEmpty || order.code.contains(query)) &&
            (status == null || status == order.status)
        ? [order]
        : <Order>[];
    return Paginated(
      items: items,
      currentPage: 1,
      perPage: 20,
      total: items.length,
      lastPage: 1,
    );
  }

  @override
  Future<Order> get(int storeId, int id) async => order;

  @override
  Future<Order> cancel(int storeId, int id, String reason) async {
    cancelReason = reason;
    return order = Order.fromJson(_orderJson(status: 'cancelled'));
  }
}

Future<_Orders> _pump(
  WidgetTester tester, {
  Set<String> permissions = const {'orders.view'},
}) async {
  final repo = _Orders();
  final router = GoRouter(
    routes: [
      GoRoute(
        path: '/',
        builder: (_, _) => const OrdersPage(),
        routes: [
          GoRoute(
            path: 'orders/:storeId/:id',
            builder: (_, s) => OrderDetailPage(
              storeId: int.parse(s.pathParameters['storeId']!),
              orderId: int.parse(s.pathParameters['id']!),
            ),
          ),
        ],
      ),
    ],
  );
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        orderRepositoryProvider.overrideWithValue(repo),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: User(
              id: 1,
              name: 'M',
              email: 'm@x',
              permissions: permissions,
              stores: const [UserStore(id: 1, name: 'Main', code: 'MAIN')],
            ),
          ),
        ),
      ],
      child: MaterialApp.router(routerConfig: router),
    ),
  );
  await tester.pumpAndSettle();
  return repo;
}

void main() {
  test('Order.fromJson reads totals, items and payments', () {
    final o = Order.fromJson(_orderJson());
    expect(o.code, 'ORD-000005');
    expect(o.customerName, 'Nguyễn Văn An');
    expect(o.items.single.displayName, 'Coca-Cola · Can 330ml');
    expect(o.payments.single.change, 18000);
    expect(o.changeDue, 18000);
  });

  testWidgets('list, search and open an order', (tester) async {
    final repo = await _pump(tester);
    expect(find.text('ORD-000005'), findsOneWidget);
    expect(find.text('32.000 ₫'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('order-search')), 'ORD-999');
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();
    expect(repo.lastQuery, 'ORD-999');
    expect(find.text('No orders'), findsOneWidget);
  });

  testWidgets('cashier sees the receipt but cannot cancel', (tester) async {
    await _pump(tester);
    await tester.tap(find.text('ORD-000005'));
    await tester.pumpAndSettle();
    expect(find.text('Coca-Cola · Can 330ml'), findsOneWidget);
    expect(find.text('Cash: 50.000 ₫ · change 18.000 ₫'), findsOneWidget);
    expect(find.byKey(const Key('order-cancel')), findsNothing);
  });

  testWidgets('manager cancels with a reason', (tester) async {
    final repo = await _pump(
      tester,
      permissions: const {'orders.view', 'orders.cancel'},
    );
    await tester.tap(find.text('ORD-000005'));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('order-cancel')));
    await tester.pumpAndSettle();
    expect(
      tester
          .widget<FilledButton>(find.byKey(const Key('cancel-confirm')))
          .onPressed,
      isNull,
    ); // reason required
    await tester.enterText(
      find.byKey(const Key('cancel-reason')),
      'Wrong item',
    );
    await tester.pump();
    await tester.tap(find.byKey(const Key('cancel-confirm')));
    await tester.pumpAndSettle();

    expect(repo.cancelReason, 'Wrong item');
    expect(find.text('Order cancelled'), findsOneWidget);
    expect(find.textContaining('refunded'), findsOneWidget);
    expect(find.byKey(const Key('order-cancel')), findsNothing);
  });
}
