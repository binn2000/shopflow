import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/order.dart';
import 'orders_controller.dart';
import 'orders_page.dart';
import 'receipt_printer_provider.dart';
import 'return_dialog.dart';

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
        title: Text(detail.valueOrNull?.code ?? 'Order'),
        actions: [
          if (detail.valueOrNull != null)
            IconButton(
              key: const Key('order-print'),
              tooltip: 'Print receipt',
              icon: const Icon(Icons.print_outlined),
              onPressed: () => _print(context, ref, detail.requireValue),
            ),
        ],
      ),
      body: detail.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => StateMessage(
          icon: Icons.error_outline,
          text: e is ApiException ? e.message : 'Something went wrong',
          actionLabel: 'Retry',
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
                      '${formatDateTime(o.createdAt)} · ${o.customerName ?? 'Walk-in'}',
                    ),
                  ),
                  OrderStatusLabel(o.status),
                ],
              ),
              if (o.cashierName != null) Text('Cashier: ${o.cashierName}'),
              if (o.status == OrderStatus.cancelled)
                Text(
                  'Cancelled by ${o.cancelledBy ?? '—'}: ${o.cancelReason ?? ''}',
                  style: TextStyle(color: Colors.grey.shade700),
                ),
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
                        'returned ${i.returnedQuantity}',
                    ].join('  '),
                  ),
                  trailing: Text(formatVnd(i.total)),
                ),
              const Divider(),
              row('Subtotal', o.subtotal),
              if (o.orderDiscount > 0) row('Order discount', -o.orderDiscount),
              row('Total', o.total, bold: true),
              Text(
                'incl. VAT ${formatVnd(o.vatTotal)}',
                style: Theme.of(context).textTheme.bodySmall,
              ),
              const Divider(height: 24),
              for (final p in o.payments)
                Text(
                  [
                    '${p.method.label}: ${formatVnd(p.tendered)}',
                    if (p.change > 0) 'change ${formatVnd(p.change)}',
                    if (p.reference != null) p.reference!,
                    if (p.refunded) 'refunded',
                  ].join(' · '),
                ),
              if (o.returns.isNotEmpty) ...[
                const Divider(height: 24),
                Text('Returns', style: Theme.of(context).textTheme.titleSmall),
                for (final r in o.returns)
                  ListTile(
                    key: ValueKey('return-${r.id}'),
                    contentPadding: EdgeInsets.zero,
                    title: Text('${r.code} · ${r.refundMethod.label}'),
                    subtitle: Text(
                      [
                        formatDateTime(r.createdAt),
                        if (r.createdBy != null) r.createdBy!,
                        r.reason,
                        if (!r.restock) 'written off',
                      ].join(' · '),
                    ),
                    trailing: Text('− ${formatVnd(r.refundAmount)}'),
                  ),
                row('Net of returns', o.total - o.returnedTotal, bold: true),
              ],
              const SizedBox(height: 16),
              if (canRefund && o.hasReturnableItems)
                OutlinedButton.icon(
                  key: const Key('order-return'),
                  icon: const Icon(Icons.assignment_return_outlined),
                  label: const Text('Return items'),
                  onPressed: () => _return(context, o),
                ),
              if (canCancel &&
                  o.status == OrderStatus.completed &&
                  o.returns.isEmpty)
                OutlinedButton.icon(
                  key: const Key('order-cancel'),
                  icon: const Icon(Icons.cancel_outlined),
                  label: const Text('Cancel order'),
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
    try {
      await ref.read(receiptPrinterProvider).print(o);
    } on Object {
      messenger.showSnackBar(
        const SnackBar(content: Text('Could not print the receipt')),
      );
    }
  }

  Future<void> _return(BuildContext context, Order o) async {
    final messenger = ScaffoldMessenger.of(context);
    final result = await showDialog<OrderReturn>(
      context: context,
      builder: (_) => ReturnDialog(order: o),
    );
    if (result == null) return;
    messenger.showSnackBar(
      SnackBar(
        content: Text(
          '${result.code}: give back ${formatVnd(result.refundAmount)} '
          '(${result.refundMethod.label})',
        ),
      ),
    );
  }

  Future<void> _cancel(BuildContext context, WidgetRef ref, Order o) async {
    final messenger = ScaffoldMessenger.of(context);
    final reason = await showDialog<String>(
      context: context,
      builder: (_) => const _CancelDialog(),
    );
    if (reason == null) return;
    try {
      await ref.read(orderActionsProvider).cancel(storeId, o.id, reason);
      messenger.showSnackBar(const SnackBar(content: Text('Order cancelled')));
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
      title: const Text('Cancel order?'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Text(
            'All items go back into stock and the payments are marked '
            'refunded. Return the money to the customer.',
          ),
          TextField(
            key: const Key('cancel-reason'),
            controller: _reason,
            maxLength: 500,
            decoration: const InputDecoration(labelText: 'Reason'),
            onChanged: (_) => setState(() {}),
          ),
        ],
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: const Text('Keep'),
        ),
        FilledButton(
          key: const Key('cancel-confirm'),
          onPressed: _reason.text.trim().isEmpty
              ? null
              : () => Navigator.pop(context, _reason.text.trim()),
          child: const Text('Cancel order'),
        ),
      ],
    );
  }
}
