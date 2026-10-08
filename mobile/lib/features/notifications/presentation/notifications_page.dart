import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/state_message.dart';
import '../domain/app_notification.dart';
import 'notifications_controller.dart';

IconData _icon(String kind) => switch (kind) {
  'low_stock' => Icons.inventory_2_outlined,
  'order_cancelled' => Icons.cancel_outlined,
  'goods_received' => Icons.local_shipping_outlined,
  'export_ready' => Icons.download_done_outlined,
  _ => Icons.notifications_none,
};

String _when(DateTime d) {
  String two(int v) => v.toString().padLeft(2, '0');
  return '${two(d.day)}/${two(d.month)} ${two(d.hour)}:${two(d.minute)}';
}

/// The user's own notifications, newest first. Tapping one marks it read and
/// opens the related screen.
class NotificationsPage extends ConsumerWidget {
  const NotificationsPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final state = ref.watch(notificationsControllerProvider);
    final controller = ref.read(notificationsControllerProvider.notifier);
    final anyUnread = state.valueOrNull?.any((n) => !n.isRead) ?? false;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Notifications'),
        actions: [
          TextButton(
            key: const Key('notifications-read-all'),
            onPressed: anyUnread ? controller.markAllRead : null,
            child: const Text('Mark all read'),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: controller.refresh,
        child: state.when(
          skipLoadingOnRefresh: true,
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (e, _) => StateMessage(
            icon: Icons.error_outline,
            text: e is ApiException ? e.message : 'Something went wrong',
            actionLabel: 'Retry',
            onAction: controller.refresh,
          ),
          data: (items) => items.isEmpty
              ? const StateMessage(
                  icon: Icons.notifications_none,
                  text: 'No notifications',
                )
              : ListView.separated(
                  physics: const AlwaysScrollableScrollPhysics(),
                  itemCount: items.length,
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (context, i) {
                    final n = items[i];
                    return ListTile(
                      key: ValueKey('notification-${n.id}'),
                      leading: Icon(_icon(n.kind)),
                      title: Text(
                        n.title,
                        style: TextStyle(
                          fontWeight: n.isRead
                              ? FontWeight.normal
                              : FontWeight.bold,
                        ),
                      ),
                      subtitle: Text('${n.body}\n${_when(n.createdAt)}'),
                      isThreeLine: true,
                      trailing: n.isRead
                          ? null
                          : const Icon(Icons.circle, size: 10),
                      onTap: () => _open(context, controller, n),
                    );
                  },
                ),
        ),
      ),
    );
  }

  Future<void> _open(
    BuildContext context,
    NotificationsController controller,
    AppNotification n,
  ) async {
    final route = n.route;
    final router = GoRouter.maybeOf(context);
    try {
      await controller.markRead(n);
    } on ApiException {
      // Opening the screen matters more than the read flag.
    }
    if (route != null && router != null) unawaited(router.push(route));
  }
}
