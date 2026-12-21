import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/products/domain/product_repository.dart';
import 'package:mobile/features/products/domain/product_variant.dart';
import 'package:mobile/features/products/presentation/products_controller.dart';
import 'package:mobile/features/purchases/domain/payables.dart';
import 'package:mobile/features/purchases/domain/purchase_order.dart';
import 'package:mobile/features/purchases/domain/purchasing_repository.dart';
import 'package:mobile/features/purchases/domain/supplier.dart';
import 'package:mobile/features/purchases/presentation/new_purchase_order_page.dart';
import 'package:mobile/features/purchases/presentation/payables_pages.dart';
import 'package:mobile/features/purchases/presentation/purchase_order_detail_page.dart';
import 'package:mobile/features/purchases/presentation/purchase_orders_page.dart';
import 'package:mobile/features/purchases/presentation/purchasing_controller.dart';
import 'package:mobile/features/purchases/presentation/suppliers_page.dart';

import '../auth/fakes.dart';
import 'package:mobile/l10n/app_localizations.dart';

Map<String, dynamic> _poJson({
  String status = 'ordered',
  int received = 0,
  int returned = 0,
  List<Map<String, dynamic>> receipts = const [],
  List<Map<String, dynamic>> supplierReturns = const [],
}) => {
  'id': 3,
  'code': 'PO-000003',
  'status': status,
  'store': {'id': 1, 'name': 'Main', 'code': 'MAIN'},
  'supplier': {'id': 9, 'code': 'SUP-000009', 'name': 'Coca-Cola VN'},
  'expected_at': '2026-10-15',
  'note': null,
  'total': 24 * 7200,
  'status_reason': null,
  'items': [
    {
      'product_variant_id': 1,
      'sku': 'COKE-330',
      'variant_name': 'Can 330ml',
      'product_name': 'Coca-Cola',
      'quantity_ordered': 24,
      'quantity_received': received,
      'quantity_returned': returned,
      'returnable': received - returned,
      'remaining': 24 - received,
      'unit_cost': 7200,
      'line_total': 24 * 7200,
    },
  ],
  'receipts': receipts,
  'supplier_returns': supplierReturns,
  'created_at': '2026-10-08T09:00:00+07:00',
};

class _Repo implements PurchasingRepository {
  PurchaseOrder po = PurchaseOrder.fromJson(_poJson());
  final List<Supplier> supplierList = [
    const Supplier(id: 9, code: 'SUP-000009', name: 'Coca-Cola VN'),
  ];
  List<ReceiveLineInput>? received;
  List<PurchaseLineInput>? updatedLines;
  int? updatedSupplier;
  String? updatedNote;
  List<PurchaseLineInput>? created;
  int? createdSupplier;
  bool placed = false;
  List<SupplierReturnLine>? returnedLines;
  String? returnReason;
  int owed = 100000;
  final List<({int payment, SupplierPaymentInput input})> updates = [];
  final List<({int payment, String reason})> voids = [];
  final List<({int supplier, SupplierPaymentInput input})> payments = [];

  @override
  Future<SupplierReturn> returnToSupplier(
    int storeId,
    int orderId,
    List<SupplierReturnLine> lines,
    String reason,
  ) async {
    returnedLines = lines;
    returnReason = reason;
    final qty = lines.single.quantity;
    po = PurchaseOrder.fromJson(
      _poJson(
        status: 'partially_received',
        received: 10,
        returned: qty,
        supplierReturns: [
          {
            'id': 1,
            'code': 'SRT-000001',
            'total': qty * 7200,
            'reason': reason,
            'created_at': '2026-10-09T09:00:00+07:00',
          },
        ],
      ),
    );
    return po.supplierReturns.single;
  }

  @override
  Future<PayablesOverview> payables({bool owingOnly = false}) async =>
      PayablesOverview(
        suppliers: [
          SupplierBalance(
            supplierId: 9,
            name: 'Coca-Cola VN',
            received: 172800,
            returned: 14400,
            paid: 58400 - (100000 - owed),
            balance: owed,
          ),
        ],
        totalOwed: owed,
      );

  @override
  Future<SupplierAccount> supplierAccount(int supplierId) async =>
      SupplierAccount(
        supplierId: supplierId,
        name: 'Coca-Cola VN',
        received: 172800,
        returned: 14400,
        paid: 58400,
        balance: owed,
        ledger: [
          LedgerEntry(
            type: LedgerEntryType.supplierPayment,
            id: 2,
            code: 'PAY-000002',
            date: DateTime(2026, 10, 9, 9),
            amount: -58400,
            note: 'FT123',
            method: 'bank_transfer',
            reference: 'FT123',
          ),
          LedgerEntry(
            type: LedgerEntryType.goodsReceipt,
            id: 1,
            code: 'GRN-000001',
            date: DateTime(2026, 10, 8, 9),
            amount: 172800,
            purchaseOrderCode: 'PO-000003',
          ),
        ],
      );

  @override
  Future<void> updateSupplierPayment(
    int supplierId,
    int paymentId,
    SupplierPaymentInput input,
  ) async {
    updates.add((payment: paymentId, input: input));
  }

  @override
  Future<void> voidSupplierPayment(
    int supplierId,
    int paymentId,
    String reason,
  ) async {
    voids.add((payment: paymentId, reason: reason));
  }

  @override
  Future<void> paySupplier(int supplierId, SupplierPaymentInput input) async {
    payments.add((supplier: supplierId, input: input));
    owed -= input.amount;
  }

  @override
  Future<Paginated<Supplier>> suppliers({String? query, bool? active}) async =>
      Paginated(
        items: supplierList,
        currentPage: 1,
        perPage: 100,
        total: supplierList.length,
        lastPage: 1,
      );

  @override
  Future<Supplier> createSupplier(SupplierInput input) async {
    final s = Supplier(id: 10, name: input.name, phone: input.phone);
    supplierList.add(s);
    return s;
  }

  @override
  Future<Paginated<PurchaseOrder>> purchaseOrders(
    int storeId, {
    bool open = false,
    int page = 1,
  }) async => Paginated(
    items: [po],
    currentPage: 1,
    perPage: 20,
    total: 1,
    lastPage: 1,
  );

  @override
  Future<PurchaseOrder> purchaseOrder(int storeId, int id) async => po;

  @override
  Future<PurchaseOrder> createPurchaseOrder(
    int storeId, {
    required int supplierId,
    required List<PurchaseLineInput> lines,
    String? expectedAt,
    String? note,
  }) async {
    createdSupplier = supplierId;
    created = lines;
    return po = PurchaseOrder.fromJson(_poJson(status: 'draft'));
  }

  @override
  Future<PurchaseOrder> updatePurchaseOrder(
    int storeId,
    int id, {
    required int supplierId,
    required List<PurchaseLineInput> lines,
    String? expectedAt,
    String? note,
  }) async {
    updatedSupplier = supplierId;
    updatedLines = lines;
    updatedNote = note;
    return po = PurchaseOrder.fromJson(
      _poJson(status: 'draft')
        ..['total'] = lines.fold(0, (a, l) => a + l.quantity * l.unitCost)
        ..['items'] = [
          {
            'product_variant_id': lines.first.variantId,
            'sku': 'COKE-330',
            'variant_name': 'Can 330ml',
            'product_name': 'Coca-Cola',
            'quantity_ordered': lines.first.quantity,
            'quantity_received': 0,
            'remaining': lines.first.quantity,
            'unit_cost': lines.first.unitCost,
            'line_total': lines.first.quantity * lines.first.unitCost,
          },
        ],
    );
  }

  @override
  Future<PurchaseOrder> place(int storeId, int id) async {
    placed = true;
    return po = PurchaseOrder.fromJson(_poJson());
  }

  @override
  Future<PurchaseOrder> receive(
    int storeId,
    int id,
    List<ReceiveLineInput> lines, {
    String? note,
  }) async {
    received = lines;
    if (lines.first.quantity > 24) {
      throw const ApiException(
        message: 'The given data was invalid.',
        statusCode: 422,
        errors: {
          'items.0.quantity': ['Only 24 left to receive.'],
        },
      );
    }
    return po = PurchaseOrder.fromJson(
      _poJson(
        status: 'partially_received',
        received: lines.first.quantity,
        receipts: [
          {
            'id': 1,
            'code': 'GRN-000001',
            'total': 70000,
            'note': null,
            'received_by': {'id': 2, 'name': 'Kho'},
            'created_at': '2026-10-08T10:00:00+07:00',
            'items': [],
          },
        ],
      ),
    );
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

class _Products implements ProductRepository {
  @override
  Future<VariantLookup> lookupByCode(String code) async => switch (code) {
    'COKE-330' => const VariantLookup(
      variant: ProductVariant(
        id: 1,
        name: 'Can 330ml',
        sku: 'COKE-330',
        price: 12000,
      ),
      productId: 1,
      productName: 'Coca-Cola',
    ),
    'BAG' => const VariantLookup(
      variant: ProductVariant(id: 5, name: 'Default', sku: 'BAG', price: 2000),
      productId: 5,
      productName: 'Bag',
      trackInventory: false,
    ),
    _ => throw const ApiException(message: 'Not found', statusCode: 404),
  };

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

Future<_Repo> _pump(
  WidgetTester tester, {
  required Set<String> permissions,
  String initial = '/purchase-orders',
  PurchaseOrder? order,
  Locale? locale,
}) async {
  tester.view.physicalSize = const Size(900, 1400);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final repo = _Repo();
  if (order != null) repo.po = order;
  final router = GoRouter(
    initialLocation: initial,
    routes: [
      GoRoute(path: '/suppliers', builder: (_, _) => const SuppliersPage()),
      GoRoute(
        path: '/payables',
        builder: (_, _) => const PayablesPage(),
        routes: [
          GoRoute(
            path: ':supplierId',
            builder: (_, s) => SupplierAccountPage(
              supplierId: int.parse(s.pathParameters['supplierId']!),
            ),
          ),
        ],
      ),
      GoRoute(
        path: '/purchase-orders',
        builder: (_, _) => const PurchaseOrdersPage(),
        routes: [
          GoRoute(
            path: ':storeId/new',
            builder: (_, s) => NewPurchaseOrderPage(
              storeId: int.parse(s.pathParameters['storeId']!),
            ),
          ),
          GoRoute(
            path: ':storeId/:id/edit',
            builder: (_, s) => EditPurchaseOrderPage(
              storeId: int.parse(s.pathParameters['storeId']!),
              orderId: int.parse(s.pathParameters['id']!),
            ),
          ),
          GoRoute(
            path: ':storeId/:id',
            builder: (_, s) => PurchaseOrderDetailPage(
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
        purchasingRepositoryProvider.overrideWithValue(repo),
        productRepositoryProvider.overrideWithValue(_Products()),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: User(
              id: 1,
              name: 'U',
              email: 'u@x',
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

const _warehouse = {'purchases.view', 'purchases.receive', 'suppliers.view'};
const _manager = {
  'purchases.view',
  'purchases.create',
  'purchases.receive',
  'purchases.cancel',
  'suppliers.view',
  'suppliers.manage',
};

void main() {
  test('PurchaseOrder.fromJson and receive payload', () {
    final po = PurchaseOrder.fromJson(_poJson(received: 10));
    expect(po.status.canReceive, isTrue);
    expect(po.items.single.name, 'Coca-Cola · Can 330ml');
    expect(po.items.single.remaining, 14);
    expect(const ReceiveLineInput(1, 2).toJson(), {
      'product_variant_id': 1,
      'quantity': 2,
    });
    expect(
      const ReceiveLineInput(1, 2, unitCost: 7000).toJson()['unit_cost'],
      7000,
    );
  });

  testWidgets('warehouse receives part of an order', (tester) async {
    final repo = await _pump(tester, permissions: _warehouse);
    expect(find.byKey(const Key('po-new')), findsNothing);
    await tester.tap(find.text('PO-000003 · Coca-Cola VN'));
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('po-place')), findsNothing);
    expect(find.byKey(const Key('po-cancel')), findsNothing);
    await tester.tap(find.byKey(const Key('po-receive')));
    await tester.pumpAndSettle();
    expect(
      tester
          .widget<TextField>(find.byKey(const Key('receive-qty-1')))
          .controller!
          .text,
      '24',
    ); // defaults to everything expected

    await tester.enterText(find.byKey(const Key('receive-qty-1')), '30');
    await tester.tap(find.byKey(const Key('receive-confirm')));
    await tester.pumpAndSettle();
    expect(find.text('COKE-330: only 24 left to receive'), findsOneWidget);
    expect(repo.received, isNull); // blocked locally

    await tester.enterText(find.byKey(const Key('receive-qty-1')), '10');
    await tester.enterText(find.byKey(const Key('receive-cost-1')), '7000');
    await tester.tap(find.byKey(const Key('receive-confirm')));
    await tester.pumpAndSettle();

    expect(repo.received!.single.quantity, 10);
    expect(repo.received!.single.unitCost, 7000);
    expect(find.text('Received 10/24'), findsOneWidget);
    expect(find.text('GRN-000001'), findsOneWidget);
    expect(find.text('Partially received'), findsOneWidget);
  });

  testWidgets('manager creates a draft by scanning and places it', (
    tester,
  ) async {
    final repo = await _pump(tester, permissions: _manager);
    await tester.tap(find.byKey(const Key('po-new')));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('po-save')));
    await tester.pumpAndSettle();
    expect(
      find.text('Choose a supplier and add at least one line'),
      findsOneWidget,
    );

    await tester.tap(find.byKey(const Key('po-supplier')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Coca-Cola VN').last);
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('po-code')), 'BAG');
    await tester.testTextInput.receiveAction(TextInputAction.done);
    await tester.pumpAndSettle();
    expect(find.text('Bag: stock is not tracked'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('po-code')), 'COKE-330');
    await tester.testTextInput.receiveAction(TextInputAction.done);
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('po-qty-1')), '24');
    await tester.tap(find.byKey(const Key('po-save')));
    await tester.pumpAndSettle();
    expect(
      find.text('Every line needs a quantity and a unit cost'),
      findsOneWidget,
    );

    await tester.enterText(find.byKey(const Key('po-cost-1')), '7200');
    await tester.pump();
    expect(find.text('Save draft · 172.800 ₫'), findsOneWidget);
    await tester.tap(find.byKey(const Key('po-save')));
    await tester.pumpAndSettle();

    expect(repo.createdSupplier, 9);
    expect(repo.created!.single.toJson(), {
      'product_variant_id': 1,
      'quantity': 24,
      'unit_cost': 7200,
    });
    expect(find.text('Draft'), findsOneWidget);
    await tester.tap(find.byKey(const Key('po-place')));
    await tester.pumpAndSettle();
    expect(repo.placed, isTrue);
    expect(find.text('Purchase order placed'), findsOneWidget);
  });

  testWidgets('a draft can be edited: lines are pre-filled and all saved', (
    tester,
  ) async {
    final repo = await _pump(
      tester,
      permissions: _manager,
      initial: '/purchase-orders/1/3',
      order: PurchaseOrder.fromJson(_poJson(status: 'draft')),
    );

    await tester.tap(find.byKey(const Key('po-edit')));
    await tester.pumpAndSettle();
    expect(find.text('Edit purchase order'), findsOneWidget);
    expect(find.text('Save changes · 172.800 ₫'), findsOneWidget);
    expect(find.text('Coca-Cola · Can 330ml (COKE-330)'), findsOneWidget);
    expect(
      tester
          .widget<TextFormField>(find.byKey(const Key('po-qty-1')))
          .initialValue,
      '24',
    );
    expect(
      tester
          .widget<TextFormField>(find.byKey(const Key('po-cost-1')))
          .initialValue,
      '7200',
    );

    await tester.enterText(find.byKey(const Key('po-qty-1')), '30');
    await tester.enterText(find.byKey(const Key('po-cost-1')), '7000');
    await tester.pump();
    expect(find.text('Save changes · 210.000 ₫'), findsOneWidget);
    await tester.tap(find.byKey(const Key('po-save')));
    await tester.pumpAndSettle();

    expect(repo.updatedSupplier, 9);
    expect(repo.updatedLines!.single.toJson(), {
      'product_variant_id': 1,
      'quantity': 30,
      'unit_cost': 7000,
    });
    // Back on the order, showing the saved lines.
    expect(find.byKey(const Key('po-place')), findsOneWidget);
    expect(find.text('Received 0/30'), findsOneWidget);
  });

  testWidgets('only drafts can be edited', (tester) async {
    await _pump(tester, permissions: _manager, initial: '/purchase-orders/1/3');
    expect(find.byKey(const Key('po-edit')), findsNothing); // already ordered

    final repo = await _pump(
      tester,
      permissions: _manager,
      initial: '/purchase-orders/1/3/edit',
    );
    expect(
      find.text('Only draft purchase orders can be edited.'),
      findsOneWidget,
    );
    expect(repo.updatedLines, isNull);
  });

  testWidgets('suppliers: managers add, warehouse only reads', (tester) async {
    await _pump(tester, permissions: _manager, initial: '/suppliers');
    expect(find.text('Coca-Cola VN'), findsOneWidget);
    await tester.tap(find.byTooltip('New supplier'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(find.text('Name is required'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('supplier-name')), 'Vinamilk');
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(find.text('Vinamilk'), findsOneWidget);
  });

  testWidgets('warehouse cannot add suppliers', (tester) async {
    await _pump(tester, permissions: _warehouse, initial: '/suppliers');
    expect(find.text('Coca-Cola VN'), findsOneWidget);
    expect(find.byTooltip('New supplier'), findsNothing);
  });

  testWidgets('goods received can be sent back to the supplier', (
    tester,
  ) async {
    final repo = await _pump(
      tester,
      permissions: {..._manager, 'purchases.return'},
      initial: '/purchase-orders/1/3',
      order: PurchaseOrder.fromJson(
        _poJson(status: 'partially_received', received: 10),
      ),
    );
    await tester.tap(find.byKey(const Key('po-return')));
    await tester.pumpAndSettle();

    // More than can be returned, no reason: stopped before any request.
    await tester.enterText(find.byKey(const Key('return-goods-qty-1')), '11');
    await tester.tap(find.byKey(const Key('return-goods-confirm')));
    await tester.pump();
    expect(find.text('COKE-330: only 10 can be returned'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('return-goods-qty-1')), '4');
    await tester.tap(find.byKey(const Key('return-goods-confirm')));
    await tester.pump();
    expect(find.text('Say why the goods go back'), findsOneWidget);
    expect(repo.returnedLines, isNull);

    await tester.enterText(
      find.byKey(const Key('return-goods-reason')),
      'Damaged cans',
    );
    await tester.tap(find.byKey(const Key('return-goods-confirm')));
    await tester.pumpAndSettle();

    expect(repo.returnedLines!.single.variantId, 1);
    expect(repo.returnedLines!.single.quantity, 4);
    expect(repo.returnReason, 'Damaged cans');
    expect(find.text('SRT-000001: 28.800 ₫ credited'), findsOneWidget);
    expect(
      find.byKey(const ValueKey('supplier-return-SRT-000001')),
      findsOneWidget,
    );
    expect(find.textContaining('Returned 4'), findsOneWidget);
  });

  testWidgets('the return button needs purchases.return', (tester) async {
    await _pump(
      tester,
      permissions: _manager,
      initial: '/purchase-orders/1/3',
      order: PurchaseOrder.fromJson(
        _poJson(status: 'partially_received', received: 10),
      ),
    );
    expect(find.byKey(const Key('po-return')), findsNothing);
  });

  testWidgets('purchasing screens speak Vietnamese', (tester) async {
    await _pump(
      tester,
      permissions: {..._manager, 'payables.view', 'payables.pay'},
      locale: const Locale('vi'),
    );
    expect(find.text('Đơn nhập hàng'), findsOneWidget);
    expect(find.text('Đang chờ'), findsOneWidget);
    expect(find.text('Đơn mới'), findsOneWidget);
    expect(find.text('Đã đặt'), findsWidgets); // status chip

    await tester.tap(find.text('PO-000003 · Coca-Cola VN'));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('po-receive')), findsOneWidget);
    expect(find.text('Nhận hàng'), findsOneWidget);
    expect(find.text('Hủy đơn'), findsOneWidget);
    expect(find.textContaining('Đã nhận'), findsWidgets);
  });

  testWidgets('payables speak Vietnamese: account, ledger, pay dialog', (
    tester,
  ) async {
    await _pump(
      tester,
      permissions: {..._manager, 'payables.view', 'payables.pay'},
      initial: '/payables',
      locale: const Locale('vi'),
    );
    expect(find.text('Tổng nợ'), findsOneWidget);
    await tester.tap(find.byKey(const ValueKey('payable-9')));
    await tester.pumpAndSettle();
    expect(find.text('Sổ chi tiết'), findsOneWidget);
    expect(find.text('Còn nợ'), findsOneWidget);
    expect(find.text('Thanh toán · PAY-000002'), findsOneWidget);

    await tester.tap(find.byKey(const Key('account-pay')));
    await tester.pumpAndSettle();
    expect(find.text('Thanh toán cho Coca-Cola VN'), findsOneWidget);
    expect(find.text('Thanh toán bằng'), findsOneWidget);
  });

  testWidgets('payables: overview, account and paying a supplier', (
    tester,
  ) async {
    final repo = await _pump(
      tester,
      permissions: {..._manager, 'payables.view', 'payables.pay'},
      initial: '/payables',
    );
    expect(
      tester.widget<Text>(find.byKey(const Key('payables-total'))).data,
      '100.000 ₫',
    );

    await tester.tap(find.byKey(const ValueKey('payable-9')));
    await tester.pumpAndSettle();
    expect(find.text('Coca-Cola VN'), findsOneWidget);
    expect(
      tester.widget<Text>(find.byKey(const Key('account-balance'))).data,
      '100.000 ₫',
    );
    expect(find.text('Payment · PAY-000002'), findsOneWidget);
    expect(find.text('Goods received · GRN-000001'), findsOneWidget);

    await tester.tap(find.byKey(const Key('account-pay')));
    await tester.pumpAndSettle();
    // More than is owed is stopped on the device (the server refuses it as well).
    await tester.enterText(find.byKey(const Key('pay-amount')), '100001');
    await tester.tap(find.byKey(const Key('pay-confirm')));
    await tester.pump();
    expect(find.text('Enter an amount up to 100.000 ₫'), findsOneWidget);
    expect(repo.payments, isEmpty);

    await tester.enterText(find.byKey(const Key('pay-amount')), '30000');
    await tester.enterText(find.byKey(const Key('pay-reference')), 'FT999');
    await tester.tap(find.byKey(const Key('pay-confirm')));
    await tester.pumpAndSettle();

    expect(repo.payments.single.supplier, 9);
    expect(repo.payments.single.input.toJson(), {
      'amount': 30000,
      'method': 'bank_transfer',
      'reference': 'FT999',
    });
    expect(
      tester.widget<Text>(find.byKey(const Key('account-balance'))).data,
      '70.000 ₫',
    );
  });

  testWidgets('without payables.pay the account page has no payment button', (
    tester,
  ) async {
    await _pump(
      tester,
      permissions: {..._manager, 'payables.view'},
      initial: '/payables',
    );
    await tester.tap(find.byKey(const ValueKey('payable-9')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('account-pay')), findsNothing);
  });

  testWidgets('suppliers link to their account only with payables.view', (
    tester,
  ) async {
    await _pump(tester, permissions: _manager, initial: '/suppliers');
    expect(find.byKey(const ValueKey('supplier-account-9')), findsNothing);
  });

  testWidgets('a payment can be corrected from the ledger', (tester) async {
    final repo = await _pump(
      tester,
      permissions: {..._manager, 'payables.view', 'payables.pay'},
      initial: '/payables/9',
    );
    await tester.tap(find.byKey(const ValueKey('payment-menu-2')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Edit'));
    await tester.pumpAndSettle();

    // Pre-filled with the payment; the limit is what is owed plus its own amount.
    expect(
      tester
          .widget<TextField>(find.byKey(const Key('pay-amount')))
          .controller!
          .text,
      '58400',
    );
    await tester.enterText(find.byKey(const Key('pay-amount')), '158401');
    await tester.tap(find.byKey(const Key('pay-confirm')));
    await tester.pump();
    expect(find.text('Enter an amount up to 158.400 ₫'), findsOneWidget);
    expect(repo.updates, isEmpty);

    await tester.enterText(find.byKey(const Key('pay-amount')), '50000');
    await tester.tap(find.byKey(const Key('pay-confirm')));
    await tester.pumpAndSettle();

    expect(repo.updates.single.payment, 2);
    expect(repo.updates.single.input.amount, 50000);
    expect(repo.updates.single.input.method, 'bank_transfer');
    expect(repo.updates.single.input.reference, 'FT123');
  });

  testWidgets('a payment is voided with a reason', (tester) async {
    final repo = await _pump(
      tester,
      permissions: {..._manager, 'payables.view', 'payables.pay'},
      initial: '/payables/9',
    );
    await tester.tap(find.byKey(const ValueKey('payment-menu-2')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Void'));
    await tester.pumpAndSettle();
    expect(
      tester
          .widget<FilledButton>(find.byKey(const Key('void-confirm')))
          .onPressed,
      isNull,
    ); // a reason is required
    await tester.enterText(
      find.byKey(const Key('void-reason')),
      'Wrong supplier',
    );
    await tester.pump();
    await tester.tap(find.byKey(const Key('void-confirm')));
    await tester.pumpAndSettle();

    expect(repo.voids.single.payment, 2);
    expect(repo.voids.single.reason, 'Wrong supplier');
    expect(find.text('PAY-000002 voided'), findsOneWidget);
  });

  testWidgets('no edit or void menu without payables.pay', (tester) async {
    await _pump(
      tester,
      permissions: {..._manager, 'payables.view'},
      initial: '/payables/9',
    );
    expect(find.byKey(const ValueKey('payment-menu-2')), findsNothing);
  });
}
