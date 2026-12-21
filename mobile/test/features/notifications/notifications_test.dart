import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/dashboard/presentation/home_page.dart';
import 'package:mobile/features/notifications/domain/app_notification.dart';
import 'package:mobile/features/notifications/presentation/notifications_controller.dart';
import 'package:mobile/features/notifications/presentation/notifications_page.dart';

import '../../support/fakes.dart';
import '../auth/fakes.dart';
import 'package:mobile/l10n/app_localizations.dart';

Future<FakeNotificationRepository> _pumpPage(
  WidgetTester tester,
  List<AppNotification> items,
) async {
  final repo = FakeNotificationRepository(items);
  final router = GoRouter(
    routes: [
      GoRoute(path: '/', builder: (_, _) => const NotificationsPage()),
      GoRoute(
        path: '/orders/:store/:id',
        builder: (_, s) => Scaffold(
          body: Text(
            'order ${s.pathParameters['store']}/${s.pathParameters['id']}',
          ),
        ),
      ),
      GoRoute(
        path: '/inventory',
        builder: (_, _) => const Scaffold(body: Text('stock screen')),
      ),
    ],
  );
  await tester.pumpWidget(
    ProviderScope(
      overrides: [notificationRepositoryProvider.overrideWithValue(repo)],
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
  group('AppNotification', () {
    test('reads the API list shape', () {
      final n = AppNotification.fromJson({
        'id': 'a1',
        'kind': 'order_cancelled',
        'title': 'Order ORD-000009 cancelled',
        'body': 'An cancelled ORD-000009',
        'data': {'store_id': 1, 'order_id': 9},
        'read_at': null,
        'created_at': '2026-10-08T09:30:00+07:00',
      });
      expect(n.isRead, isFalse);
      expect(n.route, '/orders/1/9');
    });

    test(
      'reads the live broadcast shape (type instead of kind, no timestamps)',
      () {
        final n = AppNotification.fromJson({
          'id': 'b2',
          'type': 'low_stock',
          'kind': 'low_stock',
          'title': 'Low stock: Coke',
          'body': 'x',
          'data': {'store_id': 1},
        });
        expect(n.kind, 'low_stock');
        expect(n.isRead, isFalse);
        expect(n.route, '/inventory');
      },
    );

    test('each kind opens the right screen, or none when ids are missing', () {
      String? route(String kind, Map<String, dynamic> data) =>
          notification('x', kind: kind, data: data).route;

      expect(
        route('goods_received', {'store_id': 2, 'purchase_order_id': 5}),
        '/purchase-orders/2/5',
      );
      expect(
        route('purchase_order_placed', {'store_id': 2, 'purchase_order_id': 6}),
        '/purchase-orders/2/6',
      );
      expect(
        route('stock_transfer_shortage', {'store_id': 2, 'transfer_id': 8}),
        '/transfers/2/8',
      );
      expect(route('supplier_paid', {'supplier_id': 4}), '/payables/4');
      expect(route('export_ready', {'export_id': 1}), '/exports');
      expect(route('order_cancelled', {'store_id': 1}), isNull);
      expect(route('goods_received', {}), isNull);
      expect(route('something_new', {'store_id': 1}), isNull);
    });
  });

  testWidgets('lists notifications, unread ones stand out', (tester) async {
    await _pumpPage(tester, [
      notification('1', title: 'Low stock: Coke'),
      notification('2', title: 'Old news', read: true),
    ]);

    expect(find.text('Low stock: Coke'), findsOneWidget);
    final unread = tester.widget<Text>(find.text('Low stock: Coke'));
    final read = tester.widget<Text>(find.text('Old news'));
    expect(unread.style?.fontWeight, FontWeight.bold);
    expect(read.style?.fontWeight, FontWeight.normal);
    expect(find.byIcon(Icons.circle), findsOneWidget); // one unread dot
  });

  testWidgets('tapping marks it read and opens the related screen', (
    tester,
  ) async {
    final repo = await _pumpPage(tester, [
      notification(
        '9',
        kind: 'order_cancelled',
        title: 'Order cancelled',
        data: {'store_id': 1, 'order_id': 77},
      ),
    ]);

    await tester.tap(find.text('Order cancelled'));
    await tester.pumpAndSettle();

    expect(repo.markedRead, ['9']);
    expect(find.text('order 1/77'), findsOneWidget);
  });

  testWidgets('mark all read', (tester) async {
    final repo = await _pumpPage(tester, [
      notification('1'),
      notification('2'),
    ]);

    await tester.tap(find.byKey(const Key('notifications-read-all')));
    await tester.pumpAndSettle();

    expect(repo.markAllCalls, 1);
    expect(find.byIcon(Icons.circle), findsNothing);
    expect(
      tester
          .widget<TextButton>(find.byKey(const Key('notifications-read-all')))
          .onPressed,
      isNull,
    ); // nothing left to mark
  });

  testWidgets('empty state', (tester) async {
    await _pumpPage(tester, []);
    expect(find.text('No notifications'), findsOneWidget);
  });

  testWidgets('the home bell shows how many are unread', (tester) async {
    final repo = FakeNotificationRepository([
      notification('1'),
      notification('2'),
      notification('3', read: true),
    ]);
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          notificationRepositoryProvider.overrideWithValue(repo),
          authRepositoryProvider.overrideWithValue(
            FakeAuthRepository(restored: testUser),
          ),
        ],
        child: MaterialApp(
          localizationsDelegates: AppLocalizations.localizationsDelegates,
          supportedLocales: AppLocalizations.supportedLocales,
          home: HomePage(),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('home-notifications')), findsOneWidget);
    expect(find.text('2'), findsOneWidget); // the badge
  });
}
