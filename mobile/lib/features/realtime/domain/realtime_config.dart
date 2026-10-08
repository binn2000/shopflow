/// GET /realtime/config. When [enabled] is false the server has no WebSocket
/// (BROADCAST_CONNECTION is not reverb) and the app simply works without live updates.
class RealtimeConfig {
  const RealtimeConfig({
    required this.enabled,
    this.key,
    this.scheme,
    this.port,
  });

  final bool enabled;
  final String? key;
  final String? scheme; // http | https
  final int? port;

  factory RealtimeConfig.fromJson(Map<String, dynamic> j) => RealtimeConfig(
    enabled: j['enabled'] as bool? ?? false,
    key: j['key'] as String?,
    scheme: j['scheme'] as String?,
    port: j['port'] as int?,
  );

  /// The Pusher-protocol URL on the same host as the API.
  Uri socketUrl(Uri apiBase) => Uri(
    scheme: scheme == 'https' ? 'wss' : 'ws',
    host: apiBase.host,
    port: port,
    path: '/app/$key',
    queryParameters: const {
      'protocol': '7',
      'client': 'shopflow',
      'version': '1.0',
    },
  );
}
