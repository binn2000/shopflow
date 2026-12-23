import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/online_orders/data/online_order_repository.dart';
import 'package:mobile/features/online_orders/domain/online_order.dart';
import 'package:mobile/features/online_orders/presentation/online_orders_page.dart';
import 'package:mobile/l10n/app_localizations.dart';

import '../auth/fakes.dart';

Map<String, dynamic> _json({String method = 'cash', String? paidAt}) => {
  'id': 7,
  'code': 'WEB-000007',
  'status': 'pending',
  'fulfilment': 'delivery',
  'customer_name': 'Lan',
  'phone': '0912000111',
  'email': null,
  'address': '1 Le Loi',
  'note': null,
  'delivery_fee': 20000,
  'amount_due': 40000,
  'payment_method': method,
  'paid_at': paidAt,
  'expires_at': '2026-12-24T03:00:00Z',
  'created_at': '2026-12-23T03:00:00Z',
  'cancel_reason': null,
  'items': [
    {
      'product_name': 'Coke',
      'variant_name': 'Default',
      'quantity': 2,
      'total': 20000,
    },
  ],
};

class _Repo implements OnlineOrderRepository {
  _Repo(this.order);
  OnlineOrder order;
  final List<String> calls = [];

  @override
  Future<Paginated<OnlineOrder>> list(
    int storeId, {
    String? status,
    String? queue,
    int page = 1,
  }) async => Paginated(
    items: [order],
    currentPage: 1,
    perPage: 20,
    total: 1,
    lastPage: 1,
  );

  @override
  Future<OnlineOrder> confirmPayment(int storeId, int id) async {
    calls.add('confirm');
    return order = OnlineOrder.fromJson(
      _json(method: 'bank_transfer', paidAt: '2026-12-23T04:00:00Z'),
    );
  }

  @override
  Future<OnlineOrder> complete(int storeId, int id) async {
    calls.add('complete');
    return order;
  }

  @override
  Future<OnlineOrder> refund(
    int storeId,
    int id,
    String method,
    String note,
  ) async {
    calls.add('refund:$method:$note');
    return order;
  }

  @override
  Future<OnlineOrder> cancel(int storeId, int id, String reason) async {
    calls.add('cancel:$reason');
    return order;
  }
}

Future<_Repo> _open(
  WidgetTester tester,
  Set<String> permissions, {
  String method = 'cash',
  Map<String, dynamic> over = const {},
}) async {
  final repo = _Repo(OnlineOrder.fromJson({..._json(method: method), ...over}));
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        onlineOrderRepositoryProvider.overrideWithValue(repo),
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
      child: const MaterialApp(
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        home: OnlineOrdersPage(),
      ),
    ),
  );
  await tester.pumpAndSettle();
  await tester.tap(find.textContaining('WEB-000007'));
  await tester.pumpAndSettle();
  return repo;
}

void main() {
  testWidgets('a cashier sells a cash order but cannot cancel it', (
    tester,
  ) async {
    final repo = await _open(tester, {'orders.view', 'orders.create'});
    expect(find.text('40.000 ₫'), findsOneWidget);
    expect(find.byKey(const Key('web-cancel-7')), findsNothing);

    await tester.tap(find.byKey(const Key('web-complete-7')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('web-ok')));
    await tester.pumpAndSettle();

    expect(repo.calls, ['complete']);
  });

  testWidgets('a transfer is confirmed before the goods can be handed over', (
    tester,
  ) async {
    final repo = await _open(tester, {
      'orders.view',
      'orders.create',
    }, method: 'bank_transfer');
    expect(find.byKey(const Key('web-complete-7')), findsNothing);

    await tester.tap(find.byKey(const Key('web-confirm-7')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('web-ok')));
    await tester.pumpAndSettle();

    expect(repo.calls, ['confirm']);
  });

  testWidgets('cancelling needs a reason', (tester) async {
    final repo = await _open(tester, {'orders.view', 'orders.cancel'});
    await tester.tap(find.byKey(const Key('web-cancel-7')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('web-ok')));
    await tester.pumpAndSettle();
    expect(repo.calls, isEmpty);

    await tester.enterText(find.byKey(const Key('web-reason')), 'No answer');
    await tester.tap(find.byKey(const Key('web-ok')));
    await tester.pumpAndSettle();
    expect(repo.calls, ['cancel:No answer']);
  });

  testWidgets('a paid cancelled order is refunded with a note', (tester) async {
    final repo = await _open(
      tester,
      {'orders.view', 'orders.refund'},
      over: {'status': 'cancelled', 'refund_due': true},
    );
    await tester.tap(find.byKey(const Key('web-refund-7')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('web-ok')));
    await tester.pumpAndSettle();
    expect(repo.calls, isEmpty);

    await tester.enterText(find.byKey(const Key('web-refund-note')), 'FT123');
    await tester.tap(find.byKey(const Key('web-ok')));
    await tester.pumpAndSettle();
    expect(repo.calls, ['refund:bank_transfer:FT123']);
  });
}
