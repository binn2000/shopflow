import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/locale_controller.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/network/dio_client.dart';
import '../../../core/network/paged_list.dart';
import '../../../core/network/paginated.dart';
import '../../../core/utils/money.dart';
import '../../../shared/widgets/paged_list_view.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../../orders/presentation/orders_controller.dart';
import '../../orders/presentation/orders_page.dart' show formatDateTime;
import '../data/online_order_repository.dart';
import '../domain/online_order.dart';

final onlineOrderRepositoryProvider = Provider<OnlineOrderRepository>(
  (ref) => OnlineOrderRepository(ref.watch(dioProvider)),
);

typedef OnlineOrderListKey = ({int storeId, String? status, String? queue});

final onlineOrderListProvider = AsyncNotifierProvider.autoDispose
    .family<
      OnlineOrderListNotifier,
      PagedList<OnlineOrder>,
      OnlineOrderListKey
    >(OnlineOrderListNotifier.new);

class OnlineOrderListNotifier
    extends
        AutoDisposeFamilyAsyncNotifier<
          PagedList<OnlineOrder>,
          OnlineOrderListKey
        >
    with PagedLoading<OnlineOrder> {
  @override
  Future<PagedList<OnlineOrder>> build(OnlineOrderListKey arg) =>
      loadFirstPage();

  @override
  Future<Paginated<OnlineOrder>> fetchPage(int page) => ref
      .read(onlineOrderRepositoryProvider)
      .list(arg.storeId, status: arg.status, queue: arg.queue, page: page);
}

/// Orders from the public shop: confirm a transfer, hand over and record the sale, or cancel.
class OnlineOrdersPage extends ConsumerStatefulWidget {
  const OnlineOrdersPage({super.key});

  @override
  ConsumerState<OnlineOrdersPage> createState() => _OnlineOrdersPageState();
}

class _OnlineOrdersPageState extends ConsumerState<OnlineOrdersPage> {
  String? _status = 'pending';
  String? _queue;
  bool _busy = false;
  late final Timer _reload;

  @override
  void initState() {
    super.initState();
    // Live events reload the list at once; this covers a server without them
    // and orders that become overdue just by time passing.
    _reload = Timer.periodic(
      const Duration(minutes: 1),
      (_) => ref.invalidate(onlineOrderListProvider),
    );
  }

  @override
  void dispose() {
    _reload.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l = context.l10n;
    final user = ref.watch(authControllerProvider).valueOrNull;
    final stores = user?.stores ?? [];
    final storeId = ref.watch(orderStoreProvider);

    if (storeId == null) {
      return Scaffold(
        appBar: AppBar(title: Text(l.navOnlineOrders)),
        body: StateMessage(icon: Icons.store_outlined, text: l.posNotAssigned),
      );
    }
    final key = (storeId: storeId, status: _status, queue: _queue);
    final list = ref.watch(onlineOrderListProvider(key));

    return Scaffold(
      appBar: AppBar(title: Text(l.navOnlineOrders)),
      body: Column(
        children: [
          if (stores.length > 1)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
              child: DropdownButtonFormField<int>(
                initialValue: storeId,
                decoration: InputDecoration(labelText: l.commonStore),
                items: [
                  for (final s in stores)
                    DropdownMenuItem(value: s.id, child: Text(s.name)),
                ],
                onChanged: (id) =>
                    ref.read(orderStoreProvider.notifier).state = id,
              ),
            ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
            child: Wrap(
              spacing: 8,
              children: [
                for (final (status, queue, label) in [
                  ('pending', null, l.webOrderWaiting),
                  (null, 'overdue', l.webOrderOverdue),
                  (null, 'refund_due', l.webOrderRefundDue),
                  ('completed', null, l.webOrderSold),
                  ('cancelled', null, l.webOrderCancelled),
                  (null, null, l.commonAll),
                ])
                  ChoiceChip(
                    label: Text(label),
                    selected: _status == status && _queue == queue,
                    onSelected: (_) => setState(() {
                      _status = status;
                      _queue = queue;
                    }),
                  ),
              ],
            ),
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () => ref.refresh(onlineOrderListProvider(key).future),
              child: list.when(
                loading: () => const Center(child: CircularProgressIndicator()),
                error: (e, _) => StateMessage(
                  icon: Icons.error_outline,
                  text: e is ApiException
                      ? e.message
                      : l.commonSomethingWentWrong,
                  actionLabel: l.commonRetry,
                  onAction: () => ref.invalidate(onlineOrderListProvider(key)),
                ),
                data: (orders) => orders.items.isEmpty
                    ? StateMessage(
                        icon: Icons.shopping_bag_outlined,
                        text: l.webOrdersEmpty,
                      )
                    : PagedListView<OnlineOrder>(
                        list: orders,
                        onLoadMore: () => ref
                            .read(onlineOrderListProvider(key).notifier)
                            .loadMore(),
                        onRetry: () => ref
                            .read(onlineOrderListProvider(key).notifier)
                            .retryLoadMore(),
                        itemBuilder: (context, o) => _tile(storeId, o),
                      ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _tile(int storeId, OnlineOrder o) {
    final l = context.l10n;
    final user = ref.read(authControllerProvider).valueOrNull;
    final canSell = user?.can('orders.create') ?? false;
    final canCancel = user?.can('orders.cancel') ?? false;
    final canRefund = user?.can('orders.refund') ?? false;
    final payment = !o.bankTransfer
        ? l.webOrderCash
        : o.paidAt == null
        ? l.webOrderTransferWaiting
        : l.webOrderTransferReceived;

    return ExpansionTile(
      key: ValueKey('web-order-${o.id}'),
      title: Text('${o.code} · ${o.customerName}'),
      subtitle: Text(
        [
          formatDateTime(o.createdAt),
          o.delivery ? l.webOrderDelivery : l.webOrderPickup,
          payment,
          if (o.overdue) l.webOrderOverdue,
          if (o.refundDue) l.webOrderRefundDue,
          if (o.refundedAt != null) l.webOrderRefunded,
        ].join(' · '),
      ),
      trailing: Text(formatVnd(o.amountDue)),
      childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
      expandedCrossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (final line in o.items)
          Text('${line.quantity} × ${line.name} — ${formatVnd(line.total)}'),
        if (o.deliveryFee > 0)
          Text('${l.webOrderFee}: ${formatVnd(o.deliveryFee)}'),
        const SizedBox(height: 8),
        SelectableText(o.phone),
        if (o.email != null) Text(o.email!),
        if (o.address != null) Text(o.address!),
        if (o.deliveryArea != null) Text(o.deliveryArea!),
        if (o.note != null) Text(o.note!),
        if (o.cancelReason != null) Text(o.cancelReason!),
        if (o.isPending && o.paidAt == null && o.expiresAt != null)
          Text(l.webOrderHeldUntil(formatDateTime(o.expiresAt!))),
        // Money for a cancelled order: record a late transfer, then the refund.
        if (o.status == 'cancelled' &&
            canSell &&
            o.bankTransfer &&
            o.paidAt == null)
          TextButton(
            key: Key('web-late-${o.id}'),
            onPressed: _busy
                ? null
                : () => _confirm(
                    l.webOrderConfirmTransfer,
                    l.webOrderLateTransferHint,
                    (r) => r.confirmPayment(storeId, o.id),
                  ),
            child: Text(l.webOrderLateTransfer),
          ),
        if (o.refundDue && canRefund)
          FilledButton(
            key: Key('web-refund-${o.id}'),
            onPressed: _busy ? null : () => _refund(storeId, o),
            child: Text(l.webOrderRecordRefund),
          ),
        if (o.isPending) ...[
          const SizedBox(height: 8),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              if (canSell && o.awaitsTransfer)
                FilledButton(
                  key: Key('web-confirm-${o.id}'),
                  onPressed: _busy
                      ? null
                      : () => _confirm(
                          l.webOrderConfirmTransfer,
                          l.webOrderConfirmTransferHint,
                          (r) => r.confirmPayment(storeId, o.id),
                        ),
                  child: Text(l.webOrderConfirmTransfer),
                ),
              if (canSell && !o.awaitsTransfer)
                FilledButton(
                  key: Key('web-complete-${o.id}'),
                  onPressed: _busy
                      ? null
                      : () => _confirm(
                          l.webOrderSell,
                          l.webOrderSellHint,
                          (r) => r.complete(storeId, o.id),
                        ),
                  child: Text(l.webOrderSell),
                ),
              if (canCancel)
                OutlinedButton(
                  key: Key('web-cancel-${o.id}'),
                  onPressed: _busy ? null : () => _cancel(storeId, o),
                  child: Text(l.webOrderCancel),
                ),
            ],
          ),
        ],
      ],
    );
  }

  Future<void> _confirm(
    String title,
    String message,
    Future<OnlineOrder> Function(OnlineOrderRepository) action,
  ) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: Text(title),
        content: Text(message),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: Text(MaterialLocalizations.of(dialog).cancelButtonLabel),
          ),
          FilledButton(
            key: const Key('web-ok'),
            onPressed: () => Navigator.pop(dialog, true),
            child: Text(MaterialLocalizations.of(dialog).okButtonLabel),
          ),
        ],
      ),
    );
    if (ok == true) await _run(action);
  }

  Future<void> _cancel(int storeId, OnlineOrder o) async {
    var reason = '';
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: Text(dialog.l10n.webOrderCancel),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (o.paidAt != null) Text(dialog.l10n.webOrderRefundByHand),
            TextField(
              key: const Key('web-reason'),
              decoration: InputDecoration(
                labelText: dialog.l10n.webOrderReason,
              ),
              maxLength: 500,
              onChanged: (v) => reason = v.trim(),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: Text(MaterialLocalizations.of(dialog).cancelButtonLabel),
          ),
          FilledButton(
            key: const Key('web-ok'),
            onPressed: () {
              if (reason.isNotEmpty) Navigator.pop(dialog, true);
            },
            child: Text(MaterialLocalizations.of(dialog).okButtonLabel),
          ),
        ],
      ),
    );
    if (ok == true) await _run((r) => r.cancel(storeId, o.id, reason));
  }

  Future<void> _refund(int storeId, OnlineOrder o) async {
    var method = 'bank_transfer';
    var note = '';
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialog) => StatefulBuilder(
        builder: (dialog, setDialog) => AlertDialog(
          title: Text(dialog.l10n.webOrderRecordRefund),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(formatVnd(o.amountDue)),
              Wrap(
                spacing: 8,
                children: [
                  for (final (value, label) in [
                    ('bank_transfer', dialog.l10n.webOrderRefundByBank),
                    ('cash', dialog.l10n.webOrderRefundByCash),
                  ])
                    ChoiceChip(
                      label: Text(label),
                      selected: method == value,
                      onSelected: (_) => setDialog(() => method = value),
                    ),
                ],
              ),
              TextField(
                key: const Key('web-refund-note'),
                decoration: InputDecoration(
                  labelText: dialog.l10n.webOrderRefundNote,
                ),
                maxLength: 500,
                onChanged: (v) => note = v.trim(),
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog, false),
              child: Text(MaterialLocalizations.of(dialog).cancelButtonLabel),
            ),
            FilledButton(
              key: const Key('web-ok'),
              onPressed: () {
                if (note.isNotEmpty) Navigator.pop(dialog, true);
              },
              child: Text(MaterialLocalizations.of(dialog).okButtonLabel),
            ),
          ],
        ),
      ),
    );
    if (ok == true) await _run((r) => r.refund(storeId, o.id, method, note));
  }

  Future<void> _run(
    Future<OnlineOrder> Function(OnlineOrderRepository) action,
  ) async {
    final messenger = ScaffoldMessenger.of(context);
    setState(() => _busy = true);
    try {
      await action(ref.read(onlineOrderRepositoryProvider));
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    } finally {
      // Refresh either way: someone else may have handled the order meanwhile.
      ref.invalidate(onlineOrderListProvider);
      if (mounted) setState(() => _busy = false);
    }
  }
}
