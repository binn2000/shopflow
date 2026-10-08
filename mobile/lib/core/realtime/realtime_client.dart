import 'dart:async';
import 'dart:convert';

import 'package:web_socket_channel/web_socket_channel.dart';

/// A server event on a channel, e.g. `order.completed` on `private-store.1`.
class RealtimeEvent {
  const RealtimeEvent({
    required this.channel,
    required this.event,
    required this.data,
  });

  final String channel;
  final String event;
  final Map<String, dynamic> data;
}

enum RealtimeStatus { off, connecting, connected }

typedef SocketFactory = WebSocketChannel Function(Uri url);

/// Returns the Pusher `auth` signature for a private channel; the backend
/// decides whether this user may join (POST /broadcasting/auth).
typedef ChannelAuthorizer =
    Future<String> Function(String socketId, String channel);

/// Minimal Pusher-protocol client for Laravel Reverb (ADR-024), pure Dart so
/// it also runs on Flutter Web. It connects, subscribes to private channels,
/// answers pings, and reconnects with a growing delay when the link drops.
/// No business logic here: it only delivers events; the app reloads data
/// through the API.
class RealtimeClient {
  RealtimeClient({
    required this.url,
    required this.channels,
    required this.authorize,
    required SocketFactory connect,
    this.minBackoff = const Duration(seconds: 1),
    this.maxBackoff = const Duration(seconds: 30),
    this.onAuthError,
  }) : _connect = connect;

  final Uri url;
  final List<String> channels;
  final ChannelAuthorizer authorize;
  final Duration minBackoff;
  final Duration maxBackoff;

  /// Called when a channel could not be authorised (the rest keeps working).
  final void Function(String channel, Object error)? onAuthError;

  final SocketFactory _connect;
  final _events = StreamController<RealtimeEvent>.broadcast();
  final _status = StreamController<RealtimeStatus>.broadcast();

  WebSocketChannel? _socket;
  StreamSubscription<dynamic>? _subscription;
  Timer? _retry;
  int _attempts = 0;
  bool _stopped = true;
  RealtimeStatus _current = RealtimeStatus.off;

  Stream<RealtimeEvent> get events => _events.stream;
  Stream<RealtimeStatus> get statusChanges => _status.stream;
  RealtimeStatus get status => _current;

  void start() {
    if (!_stopped) return;
    _stopped = false;
    _open();
  }

  /// Stops for good: the state changes and the socket closes at once; only the
  /// final clean-up is awaited.
  Future<void> stop() async {
    _stopped = true;
    _retry?.cancel();
    final socket = _socket;
    final subscription = _subscription;
    _socket = null;
    _subscription = null;
    _set(RealtimeStatus.off);
    final closing = socket?.sink.close();
    await subscription?.cancel();
    await closing;
  }

  void _set(RealtimeStatus s) {
    if (_current == s) return;
    _current = s;
    if (!_status.isClosed) _status.add(s);
  }

  void _open() {
    _set(RealtimeStatus.connecting);
    final WebSocketChannel socket;
    try {
      socket = _connect(url);
    } on Object {
      _lost(null);
      return;
    }
    _socket = socket;
    // A refused connection fails `ready` (and ends the stream).
    socket.ready.catchError((Object _) => _lost(socket));
    _subscription = socket.stream.listen(
      (raw) => _onMessage(socket, raw),
      onError: (Object _) => _lost(socket),
      onDone: () => _lost(socket),
      cancelOnError: true,
    );
  }

  void _lost(WebSocketChannel? socket) {
    if (socket != null && socket != _socket) return; // an old connection
    _socket = null;
    _subscription?.cancel();
    _subscription = null;
    if (_stopped) return;
    _set(RealtimeStatus.connecting);
    _retry?.cancel();
    _retry = Timer(_delay(), () {
      if (!_stopped) _open();
    });
    _attempts++;
  }

  Duration _delay() {
    var d = minBackoff * (1 << _attempts.clamp(0, 10));
    if (d > maxBackoff) d = maxBackoff;
    return d;
  }

  void _send(WebSocketChannel socket, String event, Map<String, dynamic> data) {
    if (socket != _socket) return;
    socket.sink.add(jsonEncode({'event': event, 'data': data}));
  }

  Map<String, dynamic> _decode(Object? data) {
    if (data is String) {
      if (data.isEmpty) return const {};
      final v = jsonDecode(data);
      return v is Map<String, dynamic> ? v : const {};
    }
    return data is Map<String, dynamic> ? data : const {};
  }

  void _onMessage(WebSocketChannel socket, Object? raw) {
    if (socket != _socket || raw is! String) return;
    final Map<String, dynamic> message;
    try {
      final decoded = jsonDecode(raw);
      if (decoded is! Map<String, dynamic>) return;
      message = decoded;
    } on FormatException {
      return;
    }
    final event = message['event'] as String? ?? '';
    final data = _decode(message['data']);

    switch (event) {
      case 'pusher:connection_established':
        _attempts = 0;
        _set(RealtimeStatus.connected);
        final socketId = data['socket_id'] as String?;
        if (socketId != null) {
          for (final channel in channels) {
            _subscribe(socket, socketId, channel);
          }
        }
      case 'pusher:ping':
        _send(socket, 'pusher:pong', const {});
      case 'pusher:error':
        final code = data['code'] as int? ?? 0;
        if (code >= 4000 && code < 4100) {
          // Wrong key / app: reconnecting cannot help.
          unawaited(stop());
        } else {
          socket.sink.close();
          _lost(socket);
        }
      case 'pusher_internal:subscription_succeeded' || 'pusher:pong':
        break;
      default:
        if (event.startsWith('pusher')) return;
        _events.add(
          RealtimeEvent(
            channel: message['channel'] as String? ?? '',
            event: event,
            data: data,
          ),
        );
    }
  }

  Future<void> _subscribe(
    WebSocketChannel socket,
    String socketId,
    String channel,
  ) async {
    try {
      final auth = await authorize(socketId, channel);
      _send(socket, 'pusher:subscribe', {'auth': auth, 'channel': channel});
    } on Object catch (e) {
      onAuthError?.call(channel, e);
    }
  }

  Future<void> dispose() async {
    await stop();
    await _events.close();
    await _status.close();
  }
}
