import 'dart:async';
import 'dart:convert';

import 'package:stream_channel/stream_channel.dart';
import 'package:web_socket_channel/web_socket_channel.dart';

/// A scripted WebSocket for tests: push server frames with [serverSends],
/// read what the app sent from [sent].
class FakeSocket with StreamChannelMixin<dynamic> implements WebSocketChannel {
  FakeSocket({Object? connectError})
    : _ready = connectError == null
          ? Future<void>.value()
          : Future<void>.error(connectError) {
    // A refused connection must not surface as an unhandled error here.
    _ready.catchError((Object _) {});
  }

  final Future<void> _ready;
  final _incoming = StreamController<String>();
  final List<Map<String, dynamic>> sent = [];
  bool closedByApp = false;
  late final _FakeSink _sink = _FakeSink(this);

  void serverSends(String event, {String? channel, Object? data}) {
    _incoming.add(
      jsonEncode({
        'event': event,
        'channel': ?channel,
        'data': data is String ? data : jsonEncode(data ?? {}),
      }),
    );
  }

  /// The server's first frame after connecting.
  void established({String socketId = '123.456'}) => serverSends(
    'pusher:connection_established',
    data: {'socket_id': socketId, 'activity_timeout': 30},
  );

  /// The server drops the connection.
  Future<void> serverCloses() => _incoming.close();

  /// The connection breaks with a network error (the stream stays open for late frames).
  void serverFails() => _incoming.addError(Exception('connection lost'));

  @override
  Stream<dynamic> get stream => _incoming.stream;

  @override
  WebSocketSink get sink => _sink;

  @override
  Future<void> get ready => _ready;

  @override
  int? get closeCode => null;

  @override
  String? get closeReason => null;

  @override
  String? get protocol => null;
}

class _FakeSink implements WebSocketSink {
  _FakeSink(this._socket);
  final FakeSocket _socket;

  @override
  void add(dynamic data) =>
      _socket.sent.add(jsonDecode(data as String) as Map<String, dynamic>);

  @override
  void addError(Object error, [StackTrace? stackTrace]) {}

  @override
  Future<void> addStream(Stream<dynamic> stream) async {}

  @override
  Future<void> close([int? closeCode, String? closeReason]) async {
    _socket.closedByApp = true;
  }

  @override
  Future<void> get done => Future<void>.value();
}
