import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/notifications/presentation/notifications_controller.dart';
import 'package:mobile/features/orders/domain/order.dart';
import 'package:mobile/features/orders/domain/order_repository.dart';
import 'package:mobile/features/orders/presentation/orders_controller.dart';
import 'package:mobile/features/orders/presentation/orders_page.dart';

import '../features/auth/fakes.dart';
import '../support/fakes.dart';
import 'package:mobile/l10n/app_localizations.dart';

/// 45 orders served 20 per page (3 pages). Can be told to fail a page once.
class _PagedOrders implements OrderRepository {
  final int total = 45;
  final List<int> requested = [];
  int? failPageOnce;

  Order _order(int n) => Order(
    id: n,
    code: 'ORD-${n.toString().padLeft(6, '0')}',
    status: OrderStatus.completed,
    storeId: 1,
    total: 10000 * n,
    createdAt: DateTime(2026, 10, 8, 9, 30),
    itemsCount: 1,
  );

  @override
  Future<OrderReturn> returnItems(
    int storeId,
    int orderId, {
    required List<ReturnLineInput> lines,
    required String reason,
    required PaymentMethod refundMethod,
    required bool restock,
    required String key,
  }) => throw UnimplementedError();

  @override
  Future<Paginated<Order>> list(
    int storeId, {
    String? query,
    OrderStatus? status,
    bool? needsReview,
    int page = 1,
  }) async {
    requested.add(page);
    if (failPageOnce == page) {
      failPageOnce = null;
      throw const ApiException(message: 'Cannot reach the server.');
    }
    final from = (page - 1) * 20;
    final to = (from + 20).clamp(0, total);
    return Paginated(
      items: [for (var n = total - from; n > total - to; n--) _order(n)],
      currentPage: page,
      perPage: 20,
      total: total,
      lastPage: (total / 20).ceil(),
    );
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

const _key = (storeId: 1, query: '', status: null);

ProviderContainer _container(_PagedOrders repo) => ProviderContainer(
  overrides: [orderRepositoryProvider.overrideWithValue(repo)],
);

Future<void> _pumpPage(
  WidgetTester tester,
  _PagedOrders repo, {
  Size size = const Size(600, 700),
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        orderRepositoryProvider.overrideWithValue(repo),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: const User(
              id: 1,
              name: 'M',
              email: 'm@x',
              permissions: {'orders.view'},
              stores: [UserStore(id: 1, name: 'Main', code: 'MAIN')],
            ),
          ),
        ),
      ],
      child: MaterialApp(
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        home: OrdersPage(),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  group('paged notifier', () {
    test(
      'loads the first page, then appends the next ones until the end',
      () async {
        final repo = _PagedOrders();
        final c = _container(repo);
        addTearDown(c.dispose);
        final notifier = orderListProvider(_key);

        var list = await c.read(notifier.future);
        expect(list.items, hasLength(20));
        expect(list.hasMore, isTrue);
        expect(list.items.first.id, 45); // newest first

        await c.read(notifier.notifier).loadMore();
        list = c.read(notifier).requireValue;
        expect(list.items, hasLength(40));
        expect(list.page, 2);

        await c.read(notifier.notifier).loadMore();
        list = c.read(notifier).requireValue;
        expect(list.items, hasLength(45));
        expect(list.hasMore, isFalse);

        await c.read(notifier.notifier).loadMore(); // nothing left: no request
        expect(repo.requested, [1, 2, 3]);
        expect(
          list.items.map((o) => o.id).toSet(),
          hasLength(45),
        ); // no duplicates
      },
    );

    test('ignores a second load while one is running', () async {
      final repo = _PagedOrders();
      final c = _container(repo);
      addTearDown(c.dispose);
      await c.read(orderListProvider(_key).future);

      final n = c.read(orderListProvider(_key).notifier);
      await Future.wait([n.loadMore(), n.loadMore(), n.loadMore()]);

      expect(repo.requested, [1, 2]);
      expect(c.read(orderListProvider(_key)).requireValue.items, hasLength(40));
    });

    test('a failed page keeps what is loaded and can be retried', () async {
      final repo = _PagedOrders();
      final c = _container(repo);
      addTearDown(c.dispose);
      await c.read(orderListProvider(_key).future);
      repo.failPageOnce = 2;

      await c.read(orderListProvider(_key).notifier).loadMore();
      var list = c.read(orderListProvider(_key)).requireValue;
      expect(list.items, hasLength(20));
      expect(list.loadMoreFailed, isTrue);

      await c.read(orderListProvider(_key).notifier).retryLoadMore();
      list = c.read(orderListProvider(_key)).requireValue;
      expect(list.items, hasLength(40));
      expect(list.loadMoreFailed, isFalse);
    });

    test('refresh starts again from page 1', () async {
      final repo = _PagedOrders();
      final c = _container(repo);
      addTearDown(c.dispose);
      await c.read(orderListProvider(_key).future);
      await c.read(orderListProvider(_key).notifier).loadMore();

      await c.read(orderListProvider(_key).notifier).refresh();

      final list = c.read(orderListProvider(_key)).requireValue;
      expect(list.items, hasLength(20));
      expect(list.page, 1);
    });

    test(
      'notifications page the same way and keep read marks across pages',
      () async {
        final items = [for (var i = 1; i <= 3; i++) notification('$i')];
        final repo = FakeNotificationRepository(items);
        final c = ProviderContainer(
          overrides: [notificationRepositoryProvider.overrideWithValue(repo)],
        );
        addTearDown(c.dispose);

        final list = await c.read(notificationsControllerProvider.future);
        expect(list.items, hasLength(3));
        expect(list.hasMore, isFalse);

        await c.read(notificationsControllerProvider.notifier).markAllRead();
        expect(
          c
              .read(notificationsControllerProvider)
              .requireValue
              .items
              .every((n) => n.isRead),
          isTrue,
        );
      },
    );
  });

  group('paged list on screen', () {
    testWidgets('the next page loads when the end is reached', (tester) async {
      final repo = _PagedOrders();
      await _pumpPage(tester, repo);
      expect(repo.requested, [1]);
      expect(find.text('ORD-000045'), findsOneWidget);
      expect(
        find.byKey(const ValueKey('order-26')),
        findsNothing,
      ); // second page

      await tester.dragUntilVisible(
        find.byKey(const ValueKey('order-26')),
        find.byType(ListView),
        const Offset(0, -300),
      );
      await tester.pumpAndSettle();
      expect(repo.requested, containsAllInOrder([1, 2]));
      expect(find.byKey(const ValueKey('order-26')), findsOneWidget);

      await tester.dragUntilVisible(
        find.byKey(const ValueKey('order-1')),
        find.byType(ListView),
        const Offset(0, -400),
      );
      await tester.pumpAndSettle();
      expect(repo.requested, [1, 2, 3]);
      expect(
        find.byKey(const Key('paged-loading')),
        findsNothing,
      ); // the end: no spinner
    });

    testWidgets('a tall window keeps loading until it is full', (tester) async {
      final repo = _PagedOrders();
      await _pumpPage(tester, repo, size: const Size(600, 5000));

      expect(repo.requested, [1, 2, 3]); // 20 rows do not fill 5000 px
    });

    testWidgets('a failed page shows a retry button', (tester) async {
      final repo = _PagedOrders()..failPageOnce = 2;
      await _pumpPage(tester, repo, size: const Size(600, 5000));

      expect(find.byKey(const Key('paged-retry')), findsOneWidget);
      await tester.tap(find.byKey(const Key('paged-retry')));
      await tester.pumpAndSettle();

      expect(find.byKey(const Key('paged-retry')), findsNothing);
      expect(repo.requested, [1, 2, 2, 3]);
    });
  });
}
