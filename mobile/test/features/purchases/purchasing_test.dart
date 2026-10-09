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
import 'package:mobile/features/purchases/domain/purchase_order.dart';
import 'package:mobile/features/purchases/domain/purchasing_repository.dart';
import 'package:mobile/features/purchases/domain/supplier.dart';
import 'package:mobile/features/purchases/presentation/new_purchase_order_page.dart';
import 'package:mobile/features/purchases/presentation/purchase_order_detail_page.dart';
import 'package:mobile/features/purchases/presentation/purchase_orders_page.dart';
import 'package:mobile/features/purchases/presentation/purchasing_controller.dart';
import 'package:mobile/features/purchases/presentation/suppliers_page.dart';

import '../auth/fakes.dart';

Map<String, dynamic> _poJson({
  String status = 'ordered',
  int received = 0,
  List<Map<String, dynamic>> receipts = const [],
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
      'remaining': 24 - received,
      'unit_cost': 7200,
      'line_total': 24 * 7200,
    },
  ],
  'receipts': receipts,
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
      child: MaterialApp.router(routerConfig: router),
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
}
