import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/inventory/domain/inventory_repository.dart';
import 'package:mobile/features/inventory/domain/stock.dart';
import 'package:mobile/features/inventory/domain/stock_adjustment.dart';
import 'package:mobile/features/inventory/presentation/inventory_controller.dart';
import 'package:mobile/features/inventory/presentation/stock_ledger_page.dart';
import 'package:mobile/features/inventory/presentation/stock_page.dart';

import '../auth/fakes.dart';

StockLevel _level(
  int id,
  String name,
  int qty, {
  int? low,
  String variant = 'Default',
}) => StockLevel(
  variantId: id,
  productId: id,
  productName: name,
  variantName: variant,
  sku: 'SKU-$id',
  quantity: qty,
  lowStockThreshold: low,
  isLow: low != null && qty <= low,
);

class FakeInventoryRepository implements InventoryRepository {
  /// storeId -> levels
  Map<int, List<StockLevel>> levels = {};
  List<StockMovement> movements = [];
  StockFilter? lastFilter;
  ApiException? error;

  @override
  Future<Paginated<StockLevel>> stock(
    StockFilter filter, {
    int page = 1,
  }) async {
    lastFilter = filter;
    if (error != null) throw error!;
    final q = filter.query?.toLowerCase() ?? '';
    final items = (levels[filter.storeId] ?? [])
        .where((l) => l.displayName.toLowerCase().contains(q))
        .where((l) => !filter.lowOnly || l.isLow)
        .toList();
    return Paginated(
      items: items,
      currentPage: 1,
      perPage: 50,
      total: items.length,
      lastPage: 1,
    );
  }

  AdjustmentInput? lastAdjustment;

  @override
  Future<StockAdjustmentResult> adjust(
    int storeId,
    AdjustmentInput input,
  ) async {
    lastAdjustment = input;
    final line = input.lines.single;
    final list = levels[storeId]!;
    final i = list.indexWhere((l) => l.variantId == line.variantId);
    final current = list[i].quantity;
    final after = line.countedQuantity ?? current + line.quantityChange!;
    if (after < 0) {
      throw ApiException(
        message: 'Insufficient stock.',
        statusCode: 409,
        errors: {
          'stock': [
            {
              'product_variant_id': line.variantId,
              'sku': list[i].sku,
              'available': current,
              'requested': -line.quantityChange!,
            },
          ],
        },
      );
    }
    final old = list[i];
    list[i] = StockLevel(
      variantId: old.variantId,
      productId: old.productId,
      productName: old.productName,
      variantName: old.variantName,
      sku: old.sku,
      quantity: after,
    );
    movements = [
      StockMovement(
        id: 99,
        type: after >= current ? 'adjustment_in' : 'adjustment_out',
        quantityChange: after - current,
        quantityBefore: current,
        quantityAfter: after,
        createdAt: DateTime(2026, 10, 6, 10),
      ),
      ...movements,
    ];
    return const StockAdjustmentResult(id: 1, code: 'ADJ-000001');
  }

  @override
  Future<Paginated<StockMovement>> ledger(
    int storeId, {
    int? variantId,
    int page = 1,
  }) async => Paginated(
    items: movements,
    currentPage: 1,
    perPage: 50,
    total: movements.length,
    lastPage: 1,
  );
}

const _main = UserStore(id: 1, name: 'Main Store', code: 'MAIN');
const _branch = UserStore(id: 2, name: 'Branch 1', code: 'BR01');

Future<FakeInventoryRepository> _pump(
  WidgetTester tester, {
  List<UserStore> stores = const [_main, _branch],
  Set<String> permissions = const {'inventory.view', 'inventory.adjust'},
  void Function(FakeInventoryRepository)? setup,
}) async {
  final repo = FakeInventoryRepository()
    ..levels = {
      1: [
        _level(1, 'Coca-Cola', 48, low: 10, variant: 'Can 330ml'),
        _level(2, 'Choco Pie', 6, low: 10),
      ],
      2: [_level(3, 'Milk', 0, low: 10)],
    }
    ..movements = [
      StockMovement(
        id: 2,
        type: 'sale',
        quantityChange: -2,
        quantityBefore: 50,
        quantityAfter: 48,
        createdAt: DateTime(2026, 10, 6, 9, 30),
        userName: 'Demo Cashier',
      ),
      StockMovement(
        id: 1,
        type: 'adjustment_in',
        quantityChange: 50,
        quantityBefore: 0,
        quantityAfter: 50,
        createdAt: DateTime(2026, 10, 6, 8),
        note: 'Demo opening stock',
      ),
    ];
  setup?.call(repo);
  final router = GoRouter(
    initialLocation: '/inventory',
    routes: [
      GoRoute(
        path: '/inventory',
        builder: (_, _) => const StockPage(),
        routes: [
          GoRoute(
            path: ':storeId/ledger/:variantId',
            builder: (_, s) => StockLedgerPage(
              storeId: int.parse(s.pathParameters['storeId']!),
              variantId: int.parse(s.pathParameters['variantId']!),
              level: s.extra is StockLevel ? s.extra! as StockLevel : null,
            ),
          ),
        ],
      ),
    ],
  );
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        inventoryRepositoryProvider.overrideWithValue(repo),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: User(
              id: 1,
              name: 'U',
              email: 'u@shopflow.test',
              permissions: permissions,
              stores: stores,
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
  test('StockLevel / StockMovement parse API json', () {
    final l = StockLevel.fromJson({
      'product_variant_id': 5,
      'product_id': 1,
      'product_name': 'Coca-Cola',
      'variant_name': 'Can 330ml',
      'sku': 'COKE-330',
      'barcode': null,
      'is_active': true,
      'quantity': 3,
      'low_stock_threshold': 10,
      'is_low': true,
    });
    expect(l.displayName, 'Coca-Cola · Can 330ml');
    expect(l.isLow, isTrue);

    final m = StockMovement.fromJson({
      'id': 1,
      'type': 'adjustment_in',
      'quantity_change': 5,
      'quantity_before': 0,
      'quantity_after': 5,
      'product_variant': {'id': 5, 'sku': 'X', 'name': 'Default'},
      'reference': null,
      'user': {'id': 1, 'name': 'Owner'},
      'note': null,
      'created_at': '2026-10-06T08:00:00+00:00',
    });
    expect(m.typeLabel, 'Adjustment in');
    expect(m.userName, 'Owner');
  });

  testWidgets('shows stock of the first store with low-stock highlighting', (
    tester,
  ) async {
    final repo = await _pump(tester);
    expect(repo.lastFilter!.storeId, 1);
    expect(find.text('Coca-Cola · Can 330ml'), findsOneWidget);
    expect(find.text('48'), findsOneWidget);
    expect(find.text('SKU-2 · Low stock'), findsOneWidget);
  });

  testWidgets('switching store and low-stock filter reload the list', (
    tester,
  ) async {
    final repo = await _pump(tester);

    await tester.tap(find.byKey(const Key('stock-store')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Branch 1').last);
    await tester.pumpAndSettle();
    expect(repo.lastFilter!.storeId, 2);
    expect(find.text('Milk'), findsOneWidget);

    await tester.tap(find.byKey(const Key('stock-store')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Main Store').last);
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilterChip, 'Low stock'));
    await tester.pumpAndSettle();
    expect(repo.lastFilter!.lowOnly, isTrue);
    expect(find.text('Choco Pie'), findsOneWidget);
    expect(find.text('Coca-Cola · Can 330ml'), findsNothing);
  });

  testWidgets('search passes the query', (tester) async {
    final repo = await _pump(tester);
    await tester.enterText(find.byKey(const Key('stock-search')), 'choco');
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();
    expect(repo.lastFilter!.query, 'choco');
    expect(find.text('Choco Pie'), findsOneWidget);
  });

  testWidgets('single store: no store picker', (tester) async {
    await _pump(tester, stores: const [_main]);
    expect(find.byKey(const Key('stock-store')), findsNothing);
  });

  testWidgets('user without stores sees a message', (tester) async {
    await _pump(tester, stores: const []);
    expect(find.text('You are not assigned to any store'), findsOneWidget);
  });

  testWidgets('error state with retry', (tester) async {
    final repo = await _pump(
      tester,
      setup: (r) => r.error = const ApiException(
        message: 'This action is unauthorized.',
        statusCode: 403,
      ),
    );
    expect(find.text('This action is unauthorized.'), findsOneWidget);
    repo.error = null;
    await tester.tap(find.text('Retry'));
    await tester.pumpAndSettle();
    expect(find.text('48'), findsOneWidget);
  });

  testWidgets('tapping a row opens its ledger', (tester) async {
    await _pump(tester);
    await tester.tap(find.text('Coca-Cola · Can 330ml'));
    await tester.pumpAndSettle();

    expect(find.text('Sale'), findsOneWidget);
    expect(find.text('-2'), findsOneWidget);
    expect(find.text('→ 48'), findsOneWidget);
    expect(find.text('Adjustment in'), findsOneWidget);
    expect(find.textContaining('Demo opening stock'), findsOneWidget);
  });

  test('AdjustmentInput serialises change and count lines', () {
    expect(
      const AdjustmentInput(
        reason: AdjustmentReason.count,
        note: ' shelf A ',
        lines: [AdjustmentLine.count(1, 9), AdjustmentLine.change(2, -3)],
      ).toJson(),
      {
        'reason': 'count',
        'note': 'shelf A',
        'items': [
          {'product_variant_id': 1, 'counted_quantity': 9},
          {'product_variant_id': 2, 'quantity_change': -3},
        ],
      },
    );
  });

  group('adjust dialog', () {
    Future<FakeInventoryRepository> openLedger(
      WidgetTester tester, {
      Set<String> permissions = const {'inventory.view', 'inventory.adjust'},
    }) async {
      final repo = await _pump(tester, permissions: permissions);
      // The fake ledger rows belong to Coca-Cola (balance 48).
      await tester.tap(find.text('Coca-Cola · Can 330ml'));
      await tester.pumpAndSettle();
      return repo;
    }

    testWidgets('add stock updates ledger and stock list', (tester) async {
      final repo = await openLedger(tester);
      await tester.tap(find.text('Adjust'));
      await tester.pumpAndSettle();
      expect(find.text('In stock: 48'), findsOneWidget); // newest ledger row

      await tester.enterText(find.byKey(const Key('adjust-qty')), '5');
      await tester.pump();
      expect(find.text('After: 53'), findsOneWidget);
      await tester.tap(find.text('Apply'));
      await tester.pumpAndSettle();

      expect(find.byType(AlertDialog), findsNothing);
      expect(repo.lastAdjustment!.lines.single.quantityChange, 5);
      expect(repo.lastAdjustment!.reason, AdjustmentReason.found);
      expect(find.text('+5'), findsOneWidget);
    });

    testWidgets('removing more than in stock shows the 409 message', (
      tester,
    ) async {
      await openLedger(tester);
      await tester.tap(find.text('Adjust'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Remove'));
      await tester.enterText(find.byKey(const Key('adjust-qty')), '49');
      await tester.tap(find.text('Apply'));
      await tester.pumpAndSettle();

      expect(find.text('Only 48 in stock.'), findsOneWidget);
      expect(find.byType(AlertDialog), findsOneWidget);
    });

    testWidgets('count equal to the current stock is blocked locally', (
      tester,
    ) async {
      final repo = await openLedger(tester);
      await tester.tap(find.text('Adjust'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Count'));
      await tester.enterText(find.byKey(const Key('adjust-qty')), '48');
      await tester.tap(find.text('Apply'));
      await tester.pumpAndSettle();

      expect(find.text('Same as current stock'), findsOneWidget);
      expect(repo.lastAdjustment, isNull);
    });

    testWidgets('no Adjust button without inventory.adjust', (tester) async {
      await openLedger(tester, permissions: const {'inventory.view'});
      expect(find.text('Adjust'), findsNothing);
    });
  });
}
