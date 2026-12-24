import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/order.dart';
import '../domain/review_flag.dart';
import 'orders_controller.dart';
import 'orders_page.dart';
import 'receipt_printer_provider.dart';
import 'return_dialog.dart';
import '../../../core/l10n/locale_controller.dart';

/// Receipt view of an order; Manager/Owner can cancel a completed order
/// (stock returned, payments refunded — the API enforces the same rule).
class OrderDetailPage extends ConsumerWidget {
  const OrderDetailPage({
    super.key,
    required this.storeId,
    required this.orderId,
  });

  final int storeId;
  final int orderId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final key = (storeId: storeId, id: orderId);
    final detail = ref.watch(orderDetailProvider(key));
    final user = ref.watch(authControllerProvider).valueOrNull;
    final canCancel = user?.can('orders.cancel') ?? false;
    final canRefund = user?.can('orders.refund') ?? false;

    return Scaffold(
      appBar: AppBar(
        title: Text(detail.valueOrNull?.code ?? context.l10n.orderTitle),
        actions: [
          if (detail.valueOrNull != null)
            IconButton(
              key: const Key('order-print'),
              tooltip: context.l10n.orderPrintReceipt,
              icon: const Icon(Icons.print_outlined),
              onPressed: () => _print(context, ref, detail.requireValue),
            ),
        ],
      ),
      body: detail.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => StateMessage(
          icon: Icons.error_outline,
          text: e is ApiException
              ? e.message
              : context.l10n.commonSomethingWentWrong,
          actionLabel: context.l10n.commonRetry,
          onAction: () => ref.invalidate(orderDetailProvider(key)),
        ),
        data: (o) {
          Widget row(String label, int amount, {bool bold = false}) {
            final style = bold ? Theme.of(context).textTheme.titleMedium : null;
            return Row(
              children: [
                Expanded(child: Text(label, style: style)),
                Text(formatVnd(amount), style: style),
              ],
            );
          }

          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      '${formatDateTime(o.createdAt)} · ${o.customerName ?? context.l10n.ordersWalkIn}',
                    ),
                  ),
                  OrderStatusLabel(o.status),
                ],
              ),
              if (o.cashierName != null)
                Text(context.l10n.orderCashier(o.cashierName!)),
              if (o.status == OrderStatus.cancelled)
                Text(
                  context.l10n.orderCancelledBy(
                    o.cancelledBy ?? '—',
                    o.cancelReason ?? '',
                  ),
                  style: TextStyle(color: Colors.grey.shade700),
                ),
              if (o.isOffline) ...[
                const SizedBox(height: 8),
                Card(
                  key: const Key('order-offline'),
                  child: Padding(
                    padding: const EdgeInsets.all(12),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          context.l10n.orderSoldOffline(
                            o.syncedAt == null
                                ? '—'
                                : formatDateTime(o.syncedAt!),
                          ),
                        ),
                        for (final f in o.reviewFlags)
                          Text('• ${reviewFlagLabel(context.l10n, f)}'),
                        if (o.reviewedAt != null)
                          Text(
                            [
                              context.l10n.orderReviewedBy(
                                o.reviewedBy ?? '—',
                                formatDateTime(o.reviewedAt!),
                              ),
                              if (o.reviewNote != null) o.reviewNote!,
                            ].join(' · '),
                          ),
                        if (o.needsReview &&
                            (user?.can('orders.review') ?? false))
                          Align(
                            alignment: Alignment.centerRight,
                            child: FilledButton.icon(
                              key: const Key('order-review'),
                              icon: const Icon(Icons.task_alt),
                              label: Text(context.l10n.orderMarkReviewed),
                              onPressed: () => _review(context, ref, o),
                            ),
                          ),
                      ],
                    ),
                  ),
                ),
              ],
              const Divider(height: 24),
              for (final i in o.items)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  title: Text(i.displayName),
                  subtitle: Text(
                    [
                      '${formatVnd(i.unitPrice)} × ${i.quantity}',
                      if (i.lineDiscount > 0) '− ${formatVnd(i.lineDiscount)}',
                      if (i.returnedQuantity > 0)
                        context.l10n.orderReturnedQty(i.returnedQuantity),
                    ].join('  '),
                  ),
                  trailing: Text(formatVnd(i.total)),
                ),
              const Divider(),
              row(context.l10n.posSubtotal, o.subtotal),
              if (o.orderDiscount > 0)
                row(context.l10n.posOrderDiscount, -o.orderDiscount),
              row(context.l10n.posTotal, o.total, bold: true),
              if (o.deliveryFee > 0)
                row(context.l10n.webOrderFee, o.deliveryFee),
              Text(
                context.l10n.orderInclVat(formatVnd(o.vatTotal)),
                style: Theme.of(context).textTheme.bodySmall,
              ),
              const Divider(height: 24),
              for (final p in o.payments)
                Text(
                  [
                    '${p.method.localized(context.l10n)}: ${formatVnd(p.tendered)}',
                    if (p.change > 0)
                      context.l10n.orderPaymentChange(formatVnd(p.change)),
                    if (p.reference != null) p.reference!,
                    if (p.refunded) context.l10n.orderPaymentRefunded,
                  ].join(' · '),
                ),
              if (o.returns.isNotEmpty) ...[
                const Divider(height: 24),
                Text(
                  context.l10n.orderReturns,
                  style: Theme.of(context).textTheme.titleSmall,
                ),
                for (final r in o.returns)
                  ListTile(
                    key: ValueKey('return-${r.id}'),
                    contentPadding: EdgeInsets.zero,
                    title: Text(
                      '${r.code} · ${r.refundMethod.localized(context.l10n)}',
                    ),
                    subtitle: Text(
                      [
                        formatDateTime(r.createdAt),
                        if (r.createdBy != null) r.createdBy!,
                        r.reason,
                        if (!r.restock) context.l10n.orderWrittenOff,
                      ].join(' · '),
                    ),
                    trailing: Text('− ${formatVnd(r.refundAmount)}'),
                  ),
                row(
                  context.l10n.orderNetOfReturns,
                  o.total - o.returnedTotal,
                  bold: true,
                ),
              ],
              const SizedBox(height: 16),
              if (canRefund && o.hasReturnableItems)
                OutlinedButton.icon(
                  key: const Key('order-return'),
                  icon: const Icon(Icons.assignment_return_outlined),
                  label: Text(context.l10n.orderReturnItems),
                  onPressed: () => _return(context, o),
                ),
              if (canCancel &&
                  o.status == OrderStatus.completed &&
                  o.returns.isEmpty)
                OutlinedButton.icon(
                  key: const Key('order-cancel'),
                  icon: const Icon(Icons.cancel_outlined),
                  label: Text(context.l10n.orderCancelOrder),
                  onPressed: () => _cancel(context, ref, o),
                ),
            ],
          );
        },
      ),
    );
  }

  Future<void> _print(BuildContext context, WidgetRef ref, Order o) async {
    final messenger = ScaffoldMessenger.of(context);
    final l10n = context.l10n;
    try {
      await ref.read(receiptPrinterProvider).print(o);
    } on Object {
      messenger.showSnackBar(SnackBar(content: Text(l10n.receiptPrintFailed)));
    }
  }

  Future<void> _return(BuildContext context, Order o) async {
    final messenger = ScaffoldMessenger.of(context);
    final l10n = context.l10n;
    final result = await showDialog<OrderReturn>(
      context: context,
      builder: (_) => ReturnDialog(order: o),
    );
    if (result == null) return;
    messenger.showSnackBar(
      SnackBar(
        content: Text(
          l10n.orderGiveBack(
            result.code,
            formatVnd(result.refundAmount),
            result.refundMethod.localized(l10n),
          ),
        ),
      ),
    );
  }

  Future<void> _review(BuildContext context, WidgetRef ref, Order o) async {
    final messenger = ScaffoldMessenger.of(context);
    final l10n = context.l10n;
    final note = await showDialog<String>(
      context: context,
      builder: (_) => const _ReviewDialog(),
    );
    if (note == null) return;
    try {
      await ref
          .read(orderActionsProvider)
          .review(storeId, o.id, note.isEmpty ? null : note);
      messenger.showSnackBar(SnackBar(content: Text(l10n.orderReviewed)));
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  Future<void> _cancel(BuildContext context, WidgetRef ref, Order o) async {
    final messenger = ScaffoldMessenger.of(context);
    final l10n = context.l10n;
    final reason = await showDialog<String>(
      context: context,
      builder: (_) => const _CancelDialog(),
    );
    if (reason == null) return;
    try {
      await ref.read(orderActionsProvider).cancel(storeId, o.id, reason);
      messenger.showSnackBar(SnackBar(content: Text(l10n.orderCancelled)));
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
  }
}

class _CancelDialog extends StatefulWidget {
  const _CancelDialog();

  @override
  State<_CancelDialog> createState() => _CancelDialogState();
}

class _CancelDialogState extends State<_CancelDialog> {
  final _reason = TextEditingController();

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text(context.l10n.orderCancelQuestion),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(context.l10n.orderCancelExplain),
          TextField(
            key: const Key('cancel-reason'),
            controller: _reason,
            maxLength: 500,
            decoration: InputDecoration(labelText: context.l10n.commonReason),
            onChanged: (_) => setState(() {}),
          ),
        ],
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: Text(context.l10n.orderKeep),
        ),
        FilledButton(
          key: const Key('cancel-confirm'),
          onPressed: _reason.text.trim().isEmpty
              ? null
              : () => Navigator.pop(context, _reason.text.trim()),
          child: Text(context.l10n.orderCancelOrder),
        ),
      ],
    );
  }
}

class _ReviewDialog extends StatefulWidget {
  const _ReviewDialog();

  @override
  State<_ReviewDialog> createState() => _ReviewDialogState();
}

class _ReviewDialogState extends State<_ReviewDialog> {
  final _note = TextEditingController();

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: Text(context.l10n.orderMarkReviewed),
    content: TextField(
      key: const Key('review-note'),
      controller: _note,
      maxLength: 500,
      decoration: InputDecoration(labelText: context.l10n.orderReviewNote),
    ),
    actions: [
      TextButton(
        onPressed: () => Navigator.pop(context),
        child: Text(context.l10n.commonClose),
      ),
      FilledButton(
        key: const Key('review-confirm'),
        onPressed: () => Navigator.pop(context, _note.text.trim()),
        child: Text(context.l10n.orderMarkReviewed),
      ),
    ],
  );
}
