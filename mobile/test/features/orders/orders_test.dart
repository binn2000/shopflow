import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/orders/data/receipt_pdf.dart';
import 'package:mobile/features/orders/domain/order.dart';
import 'package:mobile/features/orders/domain/order_repository.dart';
import 'package:mobile/features/orders/presentation/order_detail_page.dart';
import 'package:mobile/features/orders/presentation/orders_controller.dart';
import 'package:mobile/features/orders/presentation/orders_page.dart';
import 'package:mobile/features/orders/presentation/receipt_printer_provider.dart';

import '../auth/fakes.dart';
import 'package:mobile/l10n/app_localizations.dart';

Map<String, dynamic> _orderJson({String status = 'completed'}) => {
  'id': 5,
  'code': 'ORD-000005',
  'status': status,
  'store': {
    'id': 1,
    'name': 'Main',
    'code': 'MAIN',
    'address': '1 Lê Lợi, Quận 1',
    'phone': '0281234567',
  },
  'returned_total': 0,
  'returns': [],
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
      'id': 11,
      'returned_quantity': 0,
      'product_variant_id': 1,
      'product_name': 'Coca-Cola',
      'variant_name': 'Can 330ml',
      'sku': 'COKE-330',
      'unit_price': 12000,
      'vat_rate': 10,
      'quantity': 3,
      'gross': 36000,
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
  final List<
    ({
      List<ReturnLineInput> lines,
      String reason,
      String key,
      PaymentMethod method,
      bool restock,
    })
  >
  returned = [];
  ApiException? failReturn;

  @override
  Future<OrderReturn> returnItems(
    int storeId,
    int orderId, {
    required List<ReturnLineInput> lines,
    required String reason,
    required PaymentMethod refundMethod,
    required bool restock,
    required String key,
  }) async {
    final failure = failReturn;
    if (failure != null) {
      failReturn = null;
      throw failure;
    }
    returned.add((
      lines: lines,
      reason: reason,
      key: key,
      method: refundMethod,
      restock: restock,
    ));
    final refund = 12000 * lines.single.quantity;
    final json = _orderJson();
    (json['items'] as List<dynamic>).first['returned_quantity'] =
        lines.single.quantity;
    json['returned_total'] = refund;
    json['returns'] = [
      {
        'id': 1,
        'code': 'RET-000001',
        'refund_amount': refund,
        'refund_method': refundMethod.value,
        'restock': restock,
        'reason': reason,
        'created_at': '2026-10-09T09:30:00+07:00',
        'created_by': {'id': 2, 'name': 'Mai'},
      },
    ];
    order = Order.fromJson(json);
    return OrderReturn.fromJson(
      (json['returns'] as List<dynamic>).first as Map<String, dynamic>,
    );
  }

  @override
  Future<Paginated<Order>> list(
    int storeId, {
    String? query,
    OrderStatus? status,
    bool? needsReview,
    int page = 1,
  }) async {
    lastQuery = query;
    askedNeedsReview = needsReview;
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

  bool? askedNeedsReview;
  String? reviewNote;

  @override
  Future<Order> review(int storeId, int id, String? note) async {
    reviewNote = note;
    return order = Order.fromJson({
      ..._orderJson(),
      'is_offline': true,
      'needs_review': false,
      'review_flags': ['negative_stock'],
      'reviewed_at': '2026-10-09T10:00:00+07:00',
      'reviewed_by': {'id': 3, 'name': 'Lan'},
      'review_note': note,
    });
  }

  @override
  Future<Order> cancel(int storeId, int id, String reason) async {
    cancelReason = reason;
    return order = Order.fromJson(_orderJson(status: 'cancelled'));
  }
}

class _Printer implements ReceiptPrinter {
  final List<Order> printed = [];

  @override
  Future<void> print(Order order) async => printed.add(order);
}

Future<_Orders> _pump(
  WidgetTester tester, {
  Set<String> permissions = const {'orders.view'},
  _Printer? printer,
  Locale? locale,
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
        receiptPrinterProvider.overrideWithValue(printer ?? _Printer()),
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
      child: MaterialApp.router(
        locale: locale,
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        routerConfig: router,
      ),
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

  testWidgets(
    'a manager returns part of an order and is told what to give back',
    (tester) async {
      final repo = await _pump(
        tester,
        permissions: const {'orders.view', 'orders.cancel', 'orders.refund'},
      );
      await tester.tap(find.text('ORD-000005'));
      await tester.pumpAndSettle();

      await tester.tap(find.byKey(const Key('order-return')));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('return-qty-11')), findsOneWidget);
      expect(
        tester
            .widget<FilledButton>(find.byKey(const Key('return-confirm')))
            .onPressed,
        isNull,
      ); // nothing chosen yet

      await tester.tap(find.byKey(const ValueKey('return-plus-11')));
      await tester.tap(find.byKey(const ValueKey('return-plus-11')));
      await tester.pump();
      expect(find.text('2'), findsOneWidget);
      await tester.tap(find.byKey(const ValueKey('return-plus-11')));
      await tester.tap(
        find.byKey(const ValueKey('return-plus-11')),
      ); // capped at the 3 that were sold
      await tester.pump();
      await tester.tap(find.byKey(const ValueKey('return-minus-11')));
      await tester.pump();
      expect(find.text('2'), findsOneWidget);
      await tester.enterText(
        find.byKey(const Key('return-reason')),
        'Wrong size',
      );
      await tester.pump();
      await tester.tap(find.byKey(const Key('return-confirm')));
      await tester.pumpAndSettle();

      final call = repo.returned.single;
      expect(call.lines.single.orderItemId, 11);
      expect(call.lines.single.quantity, 2);
      expect(call.reason, 'Wrong size');
      expect(call.restock, isTrue);
      expect(call.key, hasLength(36));
      expect(
        find.text('RET-000001: give back 24.000 ₫ (Cash)'),
        findsOneWidget,
      );
      // The page now shows the return and no longer offers a whole-order cancel.
      expect(find.byKey(const ValueKey('return-1')), findsOneWidget);
      expect(find.textContaining('returned 2'), findsOneWidget);
      expect(find.byKey(const Key('order-cancel')), findsNothing);
      expect(
        find.byKey(const Key('order-return')),
        findsOneWidget,
      ); // 1 unit left
    },
  );

  testWidgets(
    'a failed return keeps the dialog and retries with the same key',
    (tester) async {
      final repo = await _pump(
        tester,
        permissions: const {'orders.view', 'orders.refund'},
      );
      await tester.tap(find.text('ORD-000005'));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('order-return')));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const ValueKey('return-plus-11')));
      await tester.enterText(find.byKey(const Key('return-reason')), 'Damaged');
      await tester.pump();

      repo.failReturn = const ApiException(message: 'Cannot reach the server.');
      await tester.tap(find.byKey(const Key('return-confirm')));
      await tester.pumpAndSettle();
      expect(find.textContaining('nothing is refunded twice'), findsOneWidget);
      expect(repo.returned, isEmpty);

      await tester.tap(find.byKey(const Key('return-confirm')));
      await tester.pumpAndSettle();
      expect(repo.returned, hasLength(1));
    },
  );

  testWidgets('cashiers do not see the return button', (tester) async {
    await _pump(tester);
    await tester.tap(find.text('ORD-000005'));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('order-return')), findsNothing);
  });

  testWidgets('the receipt can be printed from the order', (tester) async {
    final printer = _Printer();
    await _pump(tester, printer: printer);
    await tester.tap(find.text('ORD-000005'));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('order-print')));
    await tester.pumpAndSettle();

    expect(printer.printed.single.code, 'ORD-000005');
  });

  testWidgets('the orders pages speak Vietnamese when asked to', (
    tester,
  ) async {
    await _pump(
      tester,
      permissions: const {'orders.view', 'orders.cancel', 'orders.refund'},
      locale: const Locale('vi'),
    );
    expect(find.text('Đơn hàng'), findsWidgets);
    expect(find.text('Hoàn tất'), findsWidgets); // status chip + order status

    await tester.tap(find.text('ORD-000005'));
    await tester.pumpAndSettle();
    expect(find.text('Tạm tính'), findsOneWidget);
    expect(find.text('Hủy đơn'), findsOneWidget);
    expect(find.textContaining('Tiền mặt'), findsWidgets);

    await tester.tap(find.byKey(const Key('order-return')));
    await tester.pumpAndSettle();
    expect(find.text('Hoàn tiền bằng'), findsOneWidget);
  });

  test('the PDF receipt can be printed in Vietnamese', () async {
    TestWidgetsFlutterBinding.ensureInitialized();
    final bytes = await buildReceiptPdf(
      Order.fromJson(_orderJson()),
      l10n: await AppLocalizations.delegate.load(const Locale('vi')),
    );
    expect(String.fromCharCodes(bytes.take(5)), '%PDF-');
  });

  test('the PDF receipt is built with the store, items and totals', () async {
    TestWidgetsFlutterBinding.ensureInitialized();
    final bytes = await buildReceiptPdf(Order.fromJson(_orderJson()));

    expect(String.fromCharCodes(bytes.take(5)), '%PDF-');
    expect(bytes.length, greaterThan(2000)); // fonts are embedded
  });

  testWidgets('a refund can only go back the way the customer paid', (
    tester,
  ) async {
    final repo = await _pump(
      tester,
      permissions: const {'orders.view', 'orders.refund'},
    );
    final json = _orderJson();
    (json['payments'] as List<dynamic>).first['method'] = 'card';
    repo.order = Order.fromJson(json);
    await tester.tap(find.text('ORD-000005'));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('order-return')));
    await tester.pumpAndSettle();

    // Paid by card only: the dropdown offers nothing else, and the request says card.
    expect(find.text('Card'), findsOneWidget);
    await tester.tap(find.byKey(const ValueKey('return-plus-11')));
    await tester.enterText(find.byKey(const Key('return-reason')), 'Damaged');
    await tester.pump();
    await tester.tap(find.byKey(const Key('return-confirm')));
    await tester.pumpAndSettle();

    expect(repo.returned.single.method, PaymentMethod.card);
  });

  testWidgets('a manager sees why an offline sale was flagged and clears it', (
    tester,
  ) async {
    final repo = await _pump(
      tester,
      permissions: {'orders.view', 'orders.review'},
    );
    repo.order = Order.fromJson({
      ..._orderJson(),
      'is_offline': true,
      'needs_review': true,
      'review_flags': ['negative_stock'],
      'synced_at': '2026-10-08T10:00:00+07:00',
    });
    await tester.tap(find.text('ORD-000005'));
    await tester.pumpAndSettle();

    expect(find.textContaining('Stock went below zero'), findsOneWidget);
    await tester.tap(find.byKey(const Key('order-review')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('review-note')), 'Counted');
    await tester.tap(find.byKey(const Key('review-confirm')));
    await tester.pumpAndSettle();

    expect(repo.reviewNote, 'Counted');
    expect(find.byKey(const Key('order-review')), findsNothing);
    expect(find.textContaining('Reviewed by Lan'), findsOneWidget);
  });
}
