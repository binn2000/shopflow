import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../../../core/network/paged_list.dart';
import '../../../core/network/paginated.dart';
import '../data/notification_repository_impl.dart';
import '../domain/app_notification.dart';
import '../domain/notification_repository.dart';

final notificationRepositoryProvider = Provider<NotificationRepository>(
  (ref) => NotificationRepositoryImpl(ref.watch(dioProvider)),
);

/// Unread badge on the home screen. Errors count as 0 (the badge is a hint).
final unreadCountProvider = FutureProvider.autoDispose<int>((ref) async {
  try {
    return await ref.watch(notificationRepositoryProvider).unreadCount();
  } on Object {
    return 0;
  }
});

/// The newest notification pushed live; the app shows it as a toast.
final latestNotificationProvider = StateProvider<AppNotification?>(
  (ref) => null,
);

final notificationsControllerProvider =
    AsyncNotifierProvider.autoDispose<
      NotificationsController,
      PagedList<AppNotification>
    >(NotificationsController.new);

class NotificationsController
    extends AutoDisposeAsyncNotifier<PagedList<AppNotification>>
    with PagedLoading<AppNotification> {
  NotificationRepository get _repo => ref.read(notificationRepositoryProvider);

  @override
  Future<PagedList<AppNotification>> build() => loadFirstPage();

  @override
  Future<Paginated<AppNotification>> fetchPage(int page) =>
      _repo.list(page: page);

  Future<void> markRead(AppNotification n) async {
    if (n.isRead) return;
    final updated = await _repo.markRead(n.id);
    _replaceItems((item) => item.id == n.id ? updated : item);
    ref.invalidate(unreadCountProvider);
  }

  Future<void> markAllRead() async {
    await _repo.markAllRead();
    _replaceItems((item) => item.markedRead());
    ref.invalidate(unreadCountProvider);
  }

  void _replaceItems(AppNotification Function(AppNotification) change) {
    final current = state.valueOrNull;
    if (current == null) return;
    state = AsyncData(
      PagedList(
        items: [for (final item in current.items) change(item)],
        page: current.page,
        hasMore: current.hasMore,
      ),
    );
  }
}
