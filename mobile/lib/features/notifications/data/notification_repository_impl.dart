import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../../../core/network/paginated.dart';
import '../domain/app_notification.dart';
import '../domain/notification_repository.dart';

class NotificationRepositoryImpl implements NotificationRepository {
  const NotificationRepositoryImpl(this._dio);
  final Dio _dio;

  @override
  Future<Paginated<AppNotification>> list({int page = 1}) async =>
      Paginated.fromJson(
        await apiRequest<Map<String, dynamic>>(
          () => _dio.get<dynamic>(
            '/notifications',
            queryParameters: {'page': page, 'per_page': 50},
          ),
        ),
        AppNotification.fromJson,
      );

  @override
  Future<int> unreadCount() async =>
      (await apiRequest<Map<String, dynamic>>(
            () => _dio.get<dynamic>('/notifications/unread-count'),
          ))['count']
          as int;

  @override
  Future<AppNotification> markRead(String id) async => AppNotification.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.post<dynamic>('/notifications/$id/read'),
    ),
  );

  @override
  Future<void> markAllRead() async {
    await apiRequest<dynamic>(
      () => _dio.post<dynamic>('/notifications/read-all'),
    );
  }
}
