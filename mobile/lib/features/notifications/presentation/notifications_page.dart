import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/paged_list_view.dart';
import '../../../shared/widgets/state_message.dart';
import '../domain/app_notification.dart';
import 'notifications_controller.dart';
import '../../../core/l10n/locale_controller.dart';

IconData _icon(String kind) => switch (kind) {
  'low_stock' => Icons.inventory_2_outlined,
  'order_cancelled' => Icons.cancel_outlined,
  'online_order' => Icons.shopping_bag_outlined,
  'online_order_overdue' => Icons.schedule,
  'order_needs_review' => Icons.flag_outlined,
  'cash_difference' => Icons.point_of_sale_outlined,
  'payment_unmatched' => Icons.account_balance_outlined,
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
    final anyUnread = state.valueOrNull?.items.any((n) => !n.isRead) ?? false;

    return Scaffold(
      appBar: AppBar(
        title: Text(context.l10n.navNotifications),
        actions: [
          TextButton(
            key: const Key('notifications-read-all'),
            onPressed: anyUnread ? controller.markAllRead : null,
            child: Text(context.l10n.notifMarkAllRead),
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
            text: e is ApiException
                ? e.message
                : context.l10n.commonSomethingWentWrong,
            actionLabel: context.l10n.commonRetry,
            onAction: controller.refresh,
          ),
          data: (list) => list.items.isEmpty
              ? StateMessage(
                  icon: Icons.notifications_none,
                  text: context.l10n.notifEmpty,
                )
              : PagedListView<AppNotification>(
                  list: list,
                  onLoadMore: controller.loadMore,
                  onRetry: controller.retryLoadMore,
                  itemBuilder: (context, n) => ListTile(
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
                  ),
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
