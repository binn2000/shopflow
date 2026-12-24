import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:web_socket_channel/web_socket_channel.dart';

import '../../../core/config/app_config.dart';
import '../../../core/network/dio_client.dart';
import '../../../core/realtime/realtime_client.dart';
import '../../auth/domain/user.dart';
import '../../auth/presentation/auth_controller.dart';
import '../../exports/presentation/exports_controller.dart';
import '../../notifications/domain/app_notification.dart';
import '../../notifications/presentation/notifications_controller.dart';
import '../../inventory/presentation/inventory_controller.dart';
import '../../online_orders/presentation/online_orders_page.dart';
import '../../orders/presentation/orders_controller.dart';
import '../../purchases/presentation/purchasing_controller.dart';
import '../../reports/presentation/reports_controller.dart';
import '../../inventory/presentation/transfers_controller.dart';
import '../data/realtime_repository.dart';

final realtimeRepositoryProvider = Provider<RealtimeRepository>(
  (ref) => RealtimeRepository(ref.watch(dioProvider)),
);

/// How sockets are opened (replaceable in tests).
final socketFactoryProvider = Provider<SocketFactory>(
  (ref) =>
      (url) => WebSocketChannel.connect(url),
);

/// Live updates (TASK-026, ADR-024). Starts when someone is signed in, stops at sign-out.
/// Events only trigger reloads through the normal API providers; nothing is trusted from the socket.
final realtimeControllerProvider =
    NotifierProvider<RealtimeController, RealtimeStatus>(
      RealtimeController.new,
    );

class RealtimeController extends Notifier<RealtimeStatus> {
  RealtimeClient? _client;
  StreamSubscription<RealtimeEvent>? _events;
  StreamSubscription<RealtimeStatus>? _statuses;
  int _generation = 0; // drops results of a start that was replaced meanwhile

  @override
  RealtimeStatus build() {
    ref.onDispose(_teardown);
    final user = ref.watch(authControllerProvider).valueOrNull;
    if (user == null) return RealtimeStatus.off;
    unawaited(_start(user, ++_generation));
    return RealtimeStatus.connecting;
  }

  Future<void> _start(User user, int generation) async {
    final repo = ref.read(realtimeRepositoryProvider);
    try {
      final config = await repo.config();
      if (generation != _generation) return;
      if (!config.enabled) {
        state = RealtimeStatus.off;
        return;
      }

      // Own notifications for everyone; live sales only for those who may see the dashboard.
      final channels = [
        'private-user.${user.id}',
        if (user.can('reports.view'))
          for (final s in user.stores) 'private-store.${s.id}',
        if (user.can('inventory.view'))
          for (final s in user.stores) 'private-stock.${s.id}',
        if (user.can('orders.view'))
          for (final s in user.stores) 'private-web.${s.id}',
      ];
      final client = RealtimeClient(
        url: config.socketUrl(Uri.parse(AppConfig.apiBaseUrl)),
        channels: channels,
        authorize: repo.authorize,
        connect: ref.read(socketFactoryProvider),
      );
      _client = client;
      _statuses = client.statusChanges.listen((s) => state = s);
      _events = client.events.listen(_onEvent);
      client.start();
    } on Object {
      // Realtime is a convenience: without it the app still works through pull-to-refresh.
      if (generation == _generation) state = RealtimeStatus.off;
    }
  }

  void _teardown() {
    _generation++;
    unawaited(_events?.cancel());
    unawaited(_statuses?.cancel());
    final client = _client;
    _client = null;
    if (client != null) unawaited(client.dispose());
  }

  void _onEvent(RealtimeEvent e) {
    switch (e.event) {
      case 'notification.created':
        final n = AppNotification.fromJson({
          ...e.data,
          'id': e.data['id'] ?? '',
        });
        ref.read(latestNotificationProvider.notifier).state = n;
        ref.invalidate(unreadCountProvider);
        ref.invalidate(notificationsControllerProvider);
        if (n.kind == 'export_ready') ref.invalidate(exportsProvider);
        if (n.kind == 'goods_received' ||
            n.kind == 'purchase_order_placed' ||
            n.kind == 'purchase_order_received' ||
            n.kind == 'supplier_returned') {
          _refreshPurchasing();
        }
        if (n.kind == 'stock_adjusted' || n.kind == 'supplier_returned') {
          _refreshStock();
        }
        if (n.kind.startsWith('stock_transfer_')) _refreshTransfers();
        if (n.kind == 'supplier_returned' || n.kind == 'supplier_paid') {
          ref.invalidate(payablesOverviewProvider);
          ref.invalidate(supplierAccountProvider);
        }
        if (n.kind == 'order_returned') {
          ref.invalidate(orderListProvider);
          ref.invalidate(salesReportProvider);
        }
      case 'order.completed' || 'order.cancelled' || 'order.returned':
        ref.invalidate(dashboardProvider);
        ref.invalidate(salesReportProvider);
        ref.invalidate(orderListProvider);
      case 'online_order.changed':
        ref.invalidate(onlineOrderListProvider);
      case 'stock.changed':
        _refreshStock();
        switch (e.data['type']) {
          case 'purchase' || 'purchase_return':
            _refreshPurchasing();
          case 'transfer_in' || 'transfer_out':
            _refreshTransfers();
        }
    }
  }

  /// Quantities and the ledger; every screen that shows them reloads from the API.
  void _refreshStock() {
    ref.invalidate(stockControllerProvider);
    ref.invalidate(stockLedgerProvider);
  }

  void _refreshPurchasing() {
    ref.invalidate(purchaseOrderListProvider);
    ref.invalidate(purchaseOrderDetailProvider);
  }

  void _refreshTransfers() {
    ref.invalidate(transferListProvider);
    ref.invalidate(transferDetailProvider);
  }
}
