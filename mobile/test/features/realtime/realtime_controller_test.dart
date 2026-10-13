import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/realtime/realtime_client.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/inventory/presentation/inventory_controller.dart';
import 'package:mobile/features/notifications/presentation/notifications_controller.dart';
import 'package:mobile/features/realtime/domain/realtime_config.dart';
import 'package:mobile/features/realtime/presentation/realtime_controller.dart';
import 'package:mobile/features/reports/presentation/reports_controller.dart';

import '../../support/fake_socket.dart';
import '../../support/fakes.dart';
import '../auth/fakes.dart';
import '../inventory/fake_inventory_repository.dart';
import '../reports/report_fixtures.dart';

const _manager = User(
  id: 5,
  name: 'M',
  email: 'm@x',
  permissions: {'reports.view'},
  stores: [
    UserStore(id: 1, name: 'Main', code: 'MAIN'),
    UserStore(id: 2, name: 'Branch', code: 'BR'),
  ],
);

const _warehouse = User(
  id: 7,
  name: 'W',
  email: 'w@x',
  permissions: {'inventory.view'},
  stores: [UserStore(id: 1, name: 'Main', code: 'MAIN')],
);

const _cashier = User(
  id: 6,
  name: 'C',
  email: 'c@x',
  stores: [UserStore(id: 1, name: 'Main', code: 'MAIN')],
);

class _Setup {
  _Setup(User user, {RealtimeConfig? config, bool failConfig = false})
    : realtime = FakeRealtimeRepository(
        value:
            config ??
            const RealtimeConfig(
              enabled: true,
              key: 'app-key',
              scheme: 'http',
              port: 8080,
            ),
        fail: failConfig,
      ),
      auth = FakeAuthRepository(restored: user),
      inventory = FakeInventoryRepository() {
    notifications = FakeNotificationRepository([notification('1')]);
    reports = FakeReports();
    container = ProviderContainer(
      overrides: [
        authRepositoryProvider.overrideWithValue(auth),
        realtimeRepositoryProvider.overrideWithValue(realtime),
        notificationRepositoryProvider.overrideWithValue(notifications),
        reportRepositoryProvider.overrideWithValue(reports),
        inventoryRepositoryProvider.overrideWithValue(inventory),
        socketFactoryProvider.overrideWithValue((url) {
          urls.add(url);
          final socket = FakeSocket();
          sockets.add(socket);
          return socket;
        }),
      ],
    );
  }

  final FakeRealtimeRepository realtime;
  final FakeAuthRepository auth;
  final FakeInventoryRepository inventory;
  late final FakeNotificationRepository notifications;
  late final FakeReports reports;
  late final ProviderContainer container;
  final List<Uri> urls = [];
  final List<FakeSocket> sockets = [];

  /// Signs in (restores the session) and starts the realtime controller.
  Future<void> start() async {
    await container.read(authControllerProvider.future);
    container.listen(realtimeControllerProvider, (_, _) {});
    await pumpEventQueue();
  }

  Future<void> deliver(
    String event,
    String channel,
    Map<String, dynamic> data,
  ) async {
    sockets.single.serverSends(event, channel: channel, data: data);
    await pumpEventQueue();
  }

  Future<void> dispose() async {
    container.dispose();
    await pumpEventQueue();
  }
}

void main() {
  test(
    'connects to the API host with the key from the server and joins the right channels',
    () async {
      final s = _Setup(_manager);
      await s.start();

      expect(
        s.urls.single.toString(),
        startsWith('ws://127.0.0.1:8080/app/app-key?'),
      );
      expect(s.urls.single.queryParameters['protocol'], '7');

      s.sockets.single.established(socketId: '7.7');
      await pumpEventQueue();

      expect(
        s.container.read(realtimeControllerProvider),
        RealtimeStatus.connected,
      );
      expect(s.realtime.authorized.map((a) => a.$2), [
        'private-user.5',
        'private-store.1',
        'private-store.2',
      ]);
      expect(s.realtime.authorized.every((a) => a.$1 == '7.7'), isTrue);
      await s.dispose();
    },
  );

  test(
    'users who cannot see the dashboard only join their own channel',
    () async {
      final s = _Setup(_cashier);
      await s.start();
      s.sockets.single.established();
      await pumpEventQueue();

      expect(s.realtime.authorized.map((a) => a.$2), ['private-user.6']);
      await s.dispose();
    },
  );

  test(
    'a live notification becomes a toast, refreshes the badge and the list',
    () async {
      final s = _Setup(_manager);
      await s.start();
      s.sockets.single.established();
      await pumpEventQueue();
      final sub = s.container.listen(unreadCountProvider, (_, _) {});
      final list = s.container.listen(
        notificationsControllerProvider,
        (_, _) {},
      );
      await pumpEventQueue();
      final before = s.notifications.unreadCalls;

      s.notifications.items = [
        notification('2', title: 'Order cancelled', kind: 'order_cancelled'),
        ...s.notifications.items,
      ];
      await s.deliver('notification.created', 'private-user.5', {
        'id': '2',
        'type': 'order_cancelled',
        'kind': 'order_cancelled',
        'title': 'Order cancelled',
        'body': 'x',
        'data': {'store_id': 1, 'order_id': 9},
      });

      expect(
        s.container.read(latestNotificationProvider)?.title,
        'Order cancelled',
      );
      expect(
        s.container.read(latestNotificationProvider)?.route,
        '/orders/1/9',
      );
      expect(
        s.notifications.unreadCalls,
        greaterThan(before),
      ); // the badge was reloaded
      expect(list.read().valueOrNull?.items.map((n) => n.id), [
        '2',
        '1',
      ]); // and so was the list
      sub.close();
      list.close();
      await s.dispose();
    },
  );

  test('a sale or cancellation elsewhere reloads the dashboard', () async {
    final s = _Setup(_manager);
    await s.start();
    s.sockets.single.established();
    await pumpEventQueue();
    final dash = s.container.listen(dashboardProvider(1), (_, _) {});
    await pumpEventQueue();
    expect(s.reports.dashboardCalls, 1);

    await s.deliver('order.completed', 'private-store.1', {
      'store_id': 1,
      'order_id': 3,
      'code': 'ORD-3',
      'total': 24000,
    });
    expect(s.reports.dashboardCalls, 2);

    await s.deliver('order.cancelled', 'private-store.1', {
      'store_id': 1,
      'order_id': 3,
    });
    expect(s.reports.dashboardCalls, 3);

    await s.deliver('something.else', 'private-store.1', {});
    expect(s.reports.dashboardCalls, 3); // unknown events are ignored
    dash.close();
    await s.dispose();
  });

  test('stays off when the server has no WebSocket', () async {
    final s = _Setup(_manager, config: const RealtimeConfig(enabled: false));
    await s.start();

    expect(s.container.read(realtimeControllerProvider), RealtimeStatus.off);
    expect(s.sockets, isEmpty);
    await s.dispose();
  });

  test(
    'a failing config request leaves the app working without live updates',
    () async {
      final s = _Setup(_manager, failConfig: true);
      await s.start();

      expect(s.container.read(realtimeControllerProvider), RealtimeStatus.off);
      expect(s.sockets, isEmpty);
      await s.dispose();
    },
  );

  test('signing out closes the connection', () async {
    final s = _Setup(_manager);
    await s.start();
    s.sockets.single.established();
    await pumpEventQueue();
    expect(
      s.container.read(realtimeControllerProvider),
      RealtimeStatus.connected,
    );

    await s.container.read(authControllerProvider.notifier).logout();
    await pumpEventQueue();

    expect(s.sockets.single.closedByApp, isTrue);
    expect(s.container.read(realtimeControllerProvider), RealtimeStatus.off);
    await s.dispose();
  });

  test('the socket URL follows the server config (https → wss)', () {
    const config = RealtimeConfig(
      enabled: true,
      key: 'k',
      scheme: 'https',
      port: 443,
    );
    final url = config.socketUrl(Uri.parse('https://shop.example.com/api/v1'));

    expect(url.scheme, 'wss');
    expect(url.host, 'shop.example.com');
    expect(url.port, 443);
    expect(url.path, '/app/k');
  });

  test(
    'stock movements elsewhere reload the stock screens of users who may see stock',
    () async {
      final s = _Setup(_warehouse);
      await s.start();
      final sub = s.container.listen(stockControllerProvider, (_, _) {});
      s.sockets.single.established();
      await pumpEventQueue();
      expect(s.realtime.authorized.map((a) => a.$2), [
        'private-user.7',
        'private-stock.1',
      ]); // no store channel: no reports.view
      final before = s.inventory.stockCalls;

      await s.deliver('stock.changed', 'private-stock.1', {
        'store_id': 1,
        'type': 'purchase',
        'variant_ids': [1],
      });

      expect(s.inventory.stockCalls, greaterThan(before));
      sub.close();
      await s.dispose();
    },
  );
}
