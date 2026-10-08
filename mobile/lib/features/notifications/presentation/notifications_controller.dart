import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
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
      List<AppNotification>
    >(NotificationsController.new);

class NotificationsController
    extends AutoDisposeAsyncNotifier<List<AppNotification>> {
  NotificationRepository get _repo => ref.read(notificationRepositoryProvider);

  @override
  Future<List<AppNotification>> build() async => (await _repo.list()).items;

  Future<void> refresh() async {
    state = const AsyncLoading<List<AppNotification>>().copyWithPrevious(state);
    state = await AsyncValue.guard(() async => (await _repo.list()).items);
  }

  Future<void> markRead(AppNotification n) async {
    if (n.isRead) return;
    final updated = await _repo.markRead(n.id);
    state = AsyncData([
      for (final item in state.valueOrNull ?? <AppNotification>[])
        item.id == n.id ? updated : item,
    ]);
    ref.invalidate(unreadCountProvider);
  }

  Future<void> markAllRead() async {
    await _repo.markAllRead();
    state = AsyncData([
      for (final item in state.valueOrNull ?? <AppNotification>[])
        item.markedRead(),
    ]);
    ref.invalidate(unreadCountProvider);
  }
}
