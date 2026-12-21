import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/inventory/domain/stock_transfer.dart';
import 'package:mobile/features/inventory/presentation/inventory_controller.dart';
import 'package:mobile/features/inventory/presentation/send_transfer_page.dart';
import 'package:mobile/features/inventory/presentation/transfer_detail_page.dart';
import 'package:mobile/features/inventory/presentation/transfers_page.dart';
import 'package:mobile/features/products/domain/product_repository.dart';
import 'package:mobile/features/products/domain/product_variant.dart';
import 'package:mobile/features/products/presentation/products_controller.dart';

import '../auth/fakes.dart';
import 'fake_inventory_repository.dart';
import 'package:mobile/l10n/app_localizations.dart';

const _main = StoreRef(id: 1, name: 'Main Store', code: 'MAIN');
const _branch = StoreRef(id: 2, name: 'Branch 1', code: 'BR01');

/// Only lookupByCode is used by the send screen.
class _LookupOnlyProducts implements ProductRepository {
  @override
  Future<VariantLookup> lookupByCode(String code) async {
    if (code == 'BAG') {
      return const VariantLookup(
        variant: ProductVariant(id: 9, name: 'Default', sku: 'BAG', price: 0),
        productId: 9,
        productName: 'Plastic bag',
        trackInventory: false,
      );
    }
    if (code != '8930000000019') {
      throw const ApiException(message: 'Resource not found.', statusCode: 404);
    }
    return const VariantLookup(
      variant: ProductVariant(
        id: 1,
        name: 'Can 330ml',
        sku: 'COKE-330',
        price: 12000,
      ),
      productId: 1,
      productName: 'Coca-Cola',
    );
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

StockTransfer _transfer({
  required int id,
  required StoreRef from,
  required StoreRef to,
  TransferStatus status = TransferStatus.inTransit,
}) => StockTransfer(
  id: id,
  code: 'TRF-00000$id',
  status: status,
  from: from,
  to: to,
  itemsCount: 1,
  items: const [
    TransferItem(
      variantId: 1,
      sku: 'COKE-330',
      name: 'Coca-Cola',
      quantitySent: 8,
    ),
  ],
);

Future<FakeInventoryRepository> _pump(
  WidgetTester tester, {
  required String location,
  List<UserStore> stores = const [
    UserStore(id: 1, name: 'Main Store', code: 'MAIN'),
  ],
  Set<String> permissions = const {'inventory.view', 'inventory.adjust'},
}) async {
  final repo = FakeInventoryRepository()
    ..destinationStores = const [_branch]
    ..transfersList = [
      _transfer(id: 1, from: _branch, to: _main), // incoming to Main
      _transfer(id: 2, from: _main, to: _branch), // outgoing from Main
    ];
  final router = GoRouter(
    initialLocation: location,
    routes: [
      GoRoute(
        path: '/transfers',
        builder: (_, _) => const TransfersPage(),
        routes: [
          GoRoute(
            path: ':storeId/new',
            builder: (_, s) => SendTransferPage(
              storeId: int.parse(s.pathParameters['storeId']!),
            ),
          ),
          GoRoute(
            path: ':storeId/:id',
            builder: (_, s) => TransferDetailPage(
              storeId: int.parse(s.pathParameters['storeId']!),
              transferId: int.parse(s.pathParameters['id']!),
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
        productRepositoryProvider.overrideWithValue(_LookupOnlyProducts()),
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
      child: MaterialApp.router(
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
  test('StockTransfer parses the API resource', () {
    final t = StockTransfer.fromJson({
      'id': 3,
      'code': 'TRF-000003',
      'status': 'received',
      'from_store': {'id': 1, 'name': 'Main', 'code': 'MAIN'},
      'to_store': {'id': 2, 'name': 'Branch', 'code': 'BR01'},
      'note': null,
      'receive_note': 'one broken',
      'sent_by': {'id': 1, 'name': 'Owner'},
      'sent_at': '2026-10-06T08:00:00+00:00',
      'items': [
        {
          'product_variant_id': 1,
          'sku': 'COKE',
          'variant_name': 'Default',
          'product_name': 'Coke',
          'quantity_sent': 4,
          'quantity_received': 3,
          'shortage': 1,
        },
      ],
      'created_at': '2026-10-06T08:00:00+00:00',
    });
    expect(t.status, TransferStatus.received);
    expect(t.items.single.name, 'Coke');
    expect(t.items.single.shortage, 1);
    expect(t.sentBy, 'Owner');
  });

  testWidgets('incoming / outgoing tabs', (tester) async {
    await _pump(tester, location: '/transfers');
    expect(find.text('TRF-000001'), findsOneWidget); // incoming
    expect(find.text('TRF-000002'), findsNothing);

    await tester.tap(find.text('Outgoing'));
    await tester.pumpAndSettle();
    expect(find.text('TRF-000002'), findsOneWidget);
    expect(find.text('Main Store → Branch 1 · 1 lines'), findsOneWidget);
  });

  testWidgets('destination can receive with a shortfall', (tester) async {
    final repo = await _pump(tester, location: '/transfers/1/1');
    expect(find.text('Cancel transfer'), findsNothing); // not the source

    await tester.tap(find.text('Receive'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('receive-1')), '9');
    await tester.tap(find.text('Confirm receipt'));
    await tester.pumpAndSettle();
    expect(find.text('Cannot exceed 8'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('receive-1')), '6');
    await tester.tap(find.text('Confirm receipt'));
    await tester.pumpAndSettle();
    expect(repo.lastReceived, {1: 6});
    expect(find.text('Received 6/8'), findsOneWidget);
    expect(find.text('Received'), findsWidgets); // status chip
  });

  testWidgets('source can cancel, cannot receive', (tester) async {
    final repo = await _pump(tester, location: '/transfers/1/2');
    expect(find.text('Receive'), findsNothing);

    await tester.tap(find.text('Cancel transfer'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Cancel transfer'));
    await tester.pumpAndSettle();
    expect(repo.cancelCalls, 1);
    expect(find.text('Cancelled'), findsOneWidget);
  });

  testWidgets('view-only users get no actions', (tester) async {
    await _pump(
      tester,
      location: '/transfers/1/1',
      permissions: const {'inventory.view'},
    );
    expect(find.text('Receive'), findsNothing);
    expect(find.text('Cancel transfer'), findsNothing);
  });

  testWidgets('send: add lines by code, untracked and unknown codes rejected', (
    tester,
  ) async {
    final repo = await _pump(tester, location: '/transfers/1/new');

    await tester.enterText(find.byKey(const Key('transfer-code')), 'NOPE');
    await tester.testTextInput.receiveAction(TextInputAction.done);
    await tester.pumpAndSettle();
    expect(find.text('No product for "NOPE"'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('transfer-code')), 'BAG');
    await tester.testTextInput.receiveAction(TextInputAction.done);
    await tester.pumpAndSettle();
    expect(find.text('Plastic bag: stock is not tracked'), findsOneWidget);

    for (var i = 0; i < 2; i++) {
      await tester.enterText(
        find.byKey(const Key('transfer-code')),
        '8930000000019',
      );
      await tester.testTextInput.receiveAction(TextInputAction.done);
      await tester.pumpAndSettle();
    }
    expect(find.text('Coca-Cola · Can 330ml (COKE-330)'), findsOneWidget);

    await tester.tap(find.text('Send'));
    await tester.pumpAndSettle();
    expect(
      find.text('Choose a destination and add at least one line'),
      findsOneWidget,
    );

    await tester.tap(find.byKey(const Key('transfer-to')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Branch 1').last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Send'));
    await tester.pumpAndSettle();

    expect(repo.lastSend!.to, 2);
    expect(repo.lastSend!.lines.single.quantity, 2); // scanned twice
    expect(
      find.text('TRF-000052'),
      findsOneWidget,
    ); // detail page of the new transfer
  });

  testWidgets('send shows insufficient stock per SKU', (tester) async {
    await _pump(tester, location: '/transfers/1/new');
    await tester.enterText(
      find.byKey(const Key('transfer-code')),
      '8930000000019',
    );
    await tester.testTextInput.receiveAction(TextInputAction.done);
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('line-1')), '101');
    await tester.tap(find.byKey(const Key('transfer-to')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Branch 1').last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Send'));
    await tester.pumpAndSettle();

    expect(find.text('COKE: only 100 in stock'), findsOneWidget);
  });
}
