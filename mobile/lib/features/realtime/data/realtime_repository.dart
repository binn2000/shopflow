import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../domain/realtime_config.dart';

class RealtimeRepository {
  const RealtimeRepository(this._dio);
  final Dio _dio;

  Future<RealtimeConfig> config() async => RealtimeConfig.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>('/realtime/config'),
    ),
  );

  /// The Pusher `auth` signature for a private channel. The backend refuses
  /// (403) channels this user may not join; the answer is not wrapped in the
  /// usual envelope because the Pusher protocol expects `{auth: …}`.
  Future<String> authorize(String socketId, String channel) async {
    final res = await _dio.post<Map<String, dynamic>>(
      '/broadcasting/auth',
      data: {'socket_id': socketId, 'channel_name': channel},
    );
    return res.data!['auth'] as String;
  }
}
