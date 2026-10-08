import 'package:fake_async/fake_async.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/realtime/realtime_client.dart';

import '../support/fake_socket.dart';

void main() {
  late List<FakeSocket> sockets;
  late List<(String, String)> authCalls;

  RealtimeClient make({
    List<String> channels = const ['private-user.1', 'private-store.2'],
    Object? Function(int attempt)? connectError,
    void Function(String, Object)? onAuthError,
    Future<String> Function(String, String)? authorize,
  }) {
    sockets = [];
    authCalls = [];
    return RealtimeClient(
      url: Uri.parse('ws://127.0.0.1:8080/app/key?protocol=7'),
      channels: channels,
      authorize:
          authorize ??
          (socketId, channel) async {
            authCalls.add((socketId, channel));
            return 'key:sig-$channel';
          },
      connect: (url) {
        final socket = FakeSocket(
          connectError: connectError?.call(sockets.length),
        );
        sockets.add(socket);
        return socket;
      },
      onAuthError: onAuthError,
    );
  }

  test('subscribes to every private channel with the server signature', () {
    fakeAsync((async) {
      final client = make()..start();
      expect(client.status, RealtimeStatus.connecting);

      sockets.single.established(socketId: '9.8');
      async.flushMicrotasks();

      expect(client.status, RealtimeStatus.connected);
      expect(authCalls, [
        ('9.8', 'private-user.1'),
        ('9.8', 'private-store.2'),
      ]);
      expect(sockets.single.sent, [
        {
          'event': 'pusher:subscribe',
          'data': {
            'auth': 'key:sig-private-user.1',
            'channel': 'private-user.1',
          },
        },
        {
          'event': 'pusher:subscribe',
          'data': {
            'auth': 'key:sig-private-store.2',
            'channel': 'private-store.2',
          },
        },
      ]);
      client.dispose();
    });
  });

  test('delivers app events (data decoded) and ignores protocol frames', () {
    fakeAsync((async) {
      final client = make();
      final got = <RealtimeEvent>[];
      client.events.listen(got.add);
      client.start();
      final socket = sockets.single..established();
      async.flushMicrotasks();

      socket
        ..serverSends(
          'pusher_internal:subscription_succeeded',
          channel: 'private-user.1',
          data: {},
        )
        ..serverSends(
          'order.completed',
          channel: 'private-store.2',
          data: {'order_id': 7, 'total': 24000},
        )
        ..serverSends(
          'notification.created',
          channel: 'private-user.1',
          data: {'kind': 'low_stock', 'title': 'Low'},
        );
      async.flushMicrotasks();

      expect(got.map((e) => e.event), [
        'order.completed',
        'notification.created',
      ]);
      expect(got.first.channel, 'private-store.2');
      expect(got.first.data, {'order_id': 7, 'total': 24000});
      expect(got.last.data['kind'], 'low_stock');
      client.dispose();
    });
  });

  test('answers the server ping with a pong', () {
    fakeAsync((async) {
      final client = make(channels: const [])..start();
      sockets.single.established();
      async.flushMicrotasks();

      sockets.single.serverSends('pusher:ping');
      async.flushMicrotasks();

      expect(sockets.single.sent.last, {
        'event': 'pusher:pong',
        'data': <String, dynamic>{},
      });
      client.dispose();
    });
  });

  test('reconnects with a growing delay and resets it once connected', () {
    fakeAsync((async) {
      final client = make(channels: const [])..start();
      sockets.last.established();
      async.flushMicrotasks();

      sockets.last.serverCloses();
      async.flushMicrotasks();
      expect(client.status, RealtimeStatus.connecting);
      expect(sockets, hasLength(1));
      async.elapse(const Duration(milliseconds: 999));
      expect(sockets, hasLength(1));
      async.elapse(const Duration(milliseconds: 2));
      expect(sockets, hasLength(2)); // 1st retry after 1 s

      sockets.last.serverCloses(); // dropped again before it was established
      async.flushMicrotasks();
      async.elapse(const Duration(seconds: 1));
      expect(sockets, hasLength(2)); // now it waits 2 s
      async.elapse(const Duration(seconds: 1, milliseconds: 100));
      expect(sockets, hasLength(3));

      sockets.last.established();
      async.flushMicrotasks();
      expect(client.status, RealtimeStatus.connected);
      sockets.last.serverCloses();
      async.flushMicrotasks();
      async.elapse(const Duration(milliseconds: 1100));
      expect(sockets, hasLength(4)); // the delay is back to 1 s
      client.dispose();
    });
  });

  test('retries when the connection is refused', () {
    fakeAsync((async) {
      final client = make(
        channels: const [],
        connectError: (attempt) => attempt < 2 ? Exception('refused') : null,
      )..start();
      async.flushMicrotasks();
      expect(sockets, hasLength(1));

      async.elapse(const Duration(seconds: 1, milliseconds: 100));
      async.flushMicrotasks();
      expect(sockets, hasLength(2)); // still refused

      async.elapse(const Duration(seconds: 2, milliseconds: 100));
      async.flushMicrotasks();
      expect(sockets, hasLength(3));
      sockets.last.established();
      async.flushMicrotasks();
      expect(client.status, RealtimeStatus.connected);
      client.dispose();
    });
  });

  test('a channel that cannot be authorised does not stop the others', () {
    fakeAsync((async) {
      final failed = <String>[];
      final client = make(
        onAuthError: (channel, error) => failed.add(channel),
        authorize: (socketId, channel) async {
          if (channel == 'private-store.2') throw Exception('403');
          return 'key:ok';
        },
      )..start();
      sockets.single.established();
      async.flushMicrotasks();

      expect(failed, ['private-store.2']);
      expect(sockets.single.sent.map((m) => (m['data'] as Map)['channel']), [
        'private-user.1',
      ]);
      expect(client.status, RealtimeStatus.connected);
      client.dispose();
    });
  });

  test('a wrong-app error stops for good; other errors reconnect', () {
    fakeAsync((async) {
      final client = make(channels: const [])..start();
      sockets.single
        ..established()
        ..serverSends(
          'pusher:error',
          data: {'code': 4001, 'message': 'Application does not exist'},
        );
      async.flushMicrotasks();
      async.elapse(const Duration(minutes: 1));
      expect(client.status, RealtimeStatus.off);
      expect(sockets, hasLength(1));
      client.dispose();

      final again = make(channels: const [])..start();
      sockets.single.serverSends(
        'pusher:error',
        data: {'code': 4201, 'message': 'Pong reply not received'},
      );
      async.flushMicrotasks();
      expect(sockets.single.closedByApp, isTrue);
      async.elapse(const Duration(milliseconds: 1100));
      expect(sockets, hasLength(2));
      again.dispose();
    });
  });

  test('stop closes the socket and cancels any pending retry', () {
    fakeAsync((async) {
      final client = make(channels: const [])..start();
      sockets.single.established();
      async.flushMicrotasks();
      sockets.single.serverCloses();
      async.flushMicrotasks();

      client.stop();
      async.elapse(const Duration(minutes: 5));
      expect(sockets, hasLength(1));
      expect(client.status, RealtimeStatus.off);
      client.dispose();
    });
  });

  test('frames from a replaced connection are ignored', () {
    fakeAsync((async) {
      final client = make(channels: const []);
      final got = <RealtimeEvent>[];
      client.events.listen(got.add);
      client.start();
      final first = sockets.single..established();
      async.flushMicrotasks();
      first.serverFails();
      async.flushMicrotasks();
      async.elapse(const Duration(seconds: 2));
      sockets.last.established();
      async.flushMicrotasks();
      expect(sockets, hasLength(2));

      first.serverSends(
        'order.completed',
        channel: 'private-store.2',
        data: {'order_id': 1},
      );
      async.flushMicrotasks();

      expect(got, isEmpty);
      client.dispose();
    });
  });
}
