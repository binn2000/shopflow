import '../../../core/network/paginated.dart';
import 'app_notification.dart';

abstract class NotificationRepository {
  Future<Paginated<AppNotification>> list({int page = 1});
  Future<int> unreadCount();
  Future<AppNotification> markRead(String id);
  Future<void> markAllRead();
}
