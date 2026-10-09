import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/purchase_order.dart';
import 'purchase_orders_page.dart';
import 'purchasing_controller.dart';

/// Purchase order seen from its receiving store. Actions follow the status and
/// the user's permissions (the API enforces the same rules).
class PurchaseOrderDetailPage extends ConsumerWidget {
  const PurchaseOrderDetailPage({
    super.key,
    required this.storeId,
    required this.orderId,
  });

  final int storeId;
  final int orderId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final key = (storeId: storeId, id: orderId);
    final detail = ref.watch(purchaseOrderDetailProvider(key));
    final user = ref.watch(authControllerProvider).valueOrNull;
    bool can(String p) => user?.can(p) ?? false;

    return Scaffold(
      appBar: AppBar(title: Text(detail.valueOrNull?.code ?? 'Purchase order')),
      body: detail.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => StateMessage(
          icon: Icons.error_outline,
          text: e is ApiException ? e.message : 'Something went wrong',
          actionLabel: 'Retry',
          onAction: () => ref.invalidate(purchaseOrderDetailProvider(key)),
        ),
        data: (po) => ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    po.supplierName,
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                ),
                PurchaseStatusChip(po.status),
              ],
            ),
            if (po.expectedAt != null) Text('Expected ${po.expectedAt}'),
            if (po.note != null) Text('Note: ${po.note}'),
            if (po.statusReason != null) Text('Reason: ${po.statusReason}'),
            Text('Total ${formatVnd(po.total)}'),
            const Divider(height: 24),
            for (final i in po.items)
              ListTile(
                contentPadding: EdgeInsets.zero,
                title: Text(i.name),
                subtitle: Text('${i.sku} · ${formatVnd(i.unitCost)}'),
                trailing: Text(
                  'Received ${i.quantityReceived}/${i.quantityOrdered}',
                  key: Key('po-line-${i.variantId}'),
                ),
              ),
            if (po.receipts.isNotEmpty) ...[
              const Divider(height: 24),
              Text(
                'Goods receipts',
                style: Theme.of(context).textTheme.titleSmall,
              ),
              for (final r in po.receipts)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  dense: true,
                  title: Text(r.code),
                  subtitle: Text(r.receivedBy ?? ''),
                  trailing: Text(formatVnd(r.total)),
                ),
            ],
            const SizedBox(height: 16),
            if (po.status == PurchaseOrderStatus.draft &&
                can('purchases.create'))
              OutlinedButton.icon(
                key: const Key('po-edit'),
                icon: const Icon(Icons.edit_outlined),
                label: const Text('Edit'),
                onPressed: () =>
                    context.push('/purchase-orders/$storeId/${po.id}/edit'),
              ),
            if (po.status == PurchaseOrderStatus.draft &&
                can('purchases.create'))
              FilledButton.icon(
                key: const Key('po-place'),
                icon: const Icon(Icons.send_outlined),
                label: const Text('Place order'),
                onPressed: () => _run(
                  context,
                  () => ref
                      .read(purchaseOrderActionsProvider)
                      .place(storeId, po.id),
                  'Purchase order placed',
                ),
              ),
            if (po.status.canReceive && can('purchases.receive'))
              FilledButton.icon(
                key: const Key('po-receive'),
                icon: const Icon(Icons.inventory),
                label: const Text('Receive goods'),
                onPressed: () => showDialog<void>(
                  context: context,
                  builder: (_) => _ReceiveDialog(storeId: storeId, order: po),
                ),
              ),
            if ((po.status == PurchaseOrderStatus.draft ||
                    po.status == PurchaseOrderStatus.ordered) &&
                can('purchases.cancel'))
              OutlinedButton.icon(
                key: const Key('po-cancel'),
                icon: const Icon(Icons.cancel_outlined),
                label: const Text('Cancel order'),
                onPressed: () async {
                  final reason = await _askReason(context, 'Cancel order?');
                  if (reason == null || !context.mounted) return;
                  await _run(
                    context,
                    () => ref
                        .read(purchaseOrderActionsProvider)
                        .cancel(storeId, po.id, reason),
                    'Purchase order cancelled',
                  );
                },
              ),
            if (po.status == PurchaseOrderStatus.partiallyReceived &&
                can('purchases.cancel'))
              OutlinedButton.icon(
                key: const Key('po-close'),
                icon: const Icon(Icons.lock_outline),
                label: const Text('Close order'),
                onPressed: () async {
                  final reason = await _askReason(
                    context,
                    'Close order? The rest will not be received.',
                  );
                  if (reason == null || !context.mounted) return;
                  await _run(
                    context,
                    () => ref
                        .read(purchaseOrderActionsProvider)
                        .close(storeId, po.id, reason),
                    'Purchase order closed',
                  );
                },
              ),
          ],
        ),
      ),
    );
  }

  Future<void> _run(
    BuildContext context,
    Future<Object?> Function() op,
    String success,
  ) async {
    final messenger = ScaffoldMessenger.of(context);
    try {
      await op();
      messenger.showSnackBar(SnackBar(content: Text(success)));
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  Future<String?> _askReason(BuildContext context, String title) =>
      showDialog<String>(
        context: context,
        builder: (_) => _ReasonDialog(title: title),
      );
}

class _ReasonDialog extends StatefulWidget {
  const _ReasonDialog({required this.title});
  final String title;

  @override
  State<_ReasonDialog> createState() => _ReasonDialogState();
}

class _ReasonDialogState extends State<_ReasonDialog> {
  final _reason = TextEditingController();

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: Text(widget.title),
    content: TextField(
      key: const Key('po-reason'),
      controller: _reason,
      maxLength: 500,
      decoration: const InputDecoration(labelText: 'Reason'),
      onChanged: (_) => setState(() {}),
    ),
    actions: [
      TextButton(
        onPressed: () => Navigator.pop(context),
        child: const Text('Back'),
      ),
      FilledButton(
        key: const Key('po-reason-confirm'),
        onPressed: _reason.text.trim().isEmpty
            ? null
            : () => Navigator.pop(context, _reason.text.trim()),
        child: const Text('Confirm'),
      ),
    ],
  );
}

/// Quantities delivered now (default: everything still expected) and the
/// invoice unit cost per line (default: the price on the order).
class _ReceiveDialog extends ConsumerStatefulWidget {
  const _ReceiveDialog({required this.storeId, required this.order});
  final int storeId;
  final PurchaseOrder order;

  @override
  ConsumerState<_ReceiveDialog> createState() => _ReceiveDialogState();
}

class _ReceiveDialogState extends ConsumerState<_ReceiveDialog> {
  late final List<PurchaseOrderItem> _open = widget.order.items
      .where((i) => i.remaining > 0)
      .toList();
  late final Map<int, TextEditingController> _qty = {
    for (final i in _open)
      i.variantId: TextEditingController(text: '${i.remaining}'),
  };
  late final Map<int, TextEditingController> _cost = {
    for (final i in _open)
      i.variantId: TextEditingController(text: '${i.unitCost}'),
  };
  final _note = TextEditingController();
  bool _saving = false;
  String? _error;

  @override
  void dispose() {
    for (final c in [..._qty.values, ..._cost.values, _note]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    final lines = <ReceiveLineInput>[];
    for (final i in _open) {
      final qty = int.tryParse(_qty[i.variantId]!.text) ?? 0;
      if (qty > i.remaining) {
        setState(
          () => _error = '${i.sku}: only ${i.remaining} left to receive',
        );
        return;
      }
      if (qty == 0) continue;
      final cost = int.tryParse(_cost[i.variantId]!.text);
      lines.add(
        ReceiveLineInput(
          i.variantId,
          qty,
          unitCost: cost == null || cost == i.unitCost ? null : cost,
        ),
      );
    }
    if (lines.isEmpty) {
      setState(() => _error = 'Enter at least one received quantity');
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await ref
          .read(purchaseOrderActionsProvider)
          .receive(widget.storeId, widget.order.id, lines, note: _note.text);
      if (mounted) Navigator.of(context).pop();
    } on ApiException catch (e) {
      final first = e.errors.values
          .whereType<List<dynamic>>()
          .expand((v) => v)
          .firstOrNull;
      if (mounted) setState(() => _error = first?.toString() ?? e.message);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final digits = [FilteringTextInputFormatter.digitsOnly];
    return AlertDialog(
      title: const Text('Receive goods'),
      content: SizedBox(
        width: 440,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              for (final i in _open)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: Row(
                    children: [
                      Expanded(
                        child: Text('${i.name}\n${i.remaining} expected'),
                      ),
                      SizedBox(
                        width: 64,
                        child: TextField(
                          key: Key('receive-qty-${i.variantId}'),
                          controller: _qty[i.variantId],
                          keyboardType: TextInputType.number,
                          inputFormatters: digits,
                          textAlign: TextAlign.end,
                          decoration: const InputDecoration(labelText: 'Qty'),
                        ),
                      ),
                      const SizedBox(width: 8),
                      SizedBox(
                        width: 100,
                        child: TextField(
                          key: Key('receive-cost-${i.variantId}'),
                          controller: _cost[i.variantId],
                          keyboardType: TextInputType.number,
                          inputFormatters: digits,
                          textAlign: TextAlign.end,
                          decoration: const InputDecoration(
                            labelText: 'Unit cost',
                            suffixText: '₫',
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              TextField(
                controller: _note,
                maxLength: 500,
                decoration: const InputDecoration(labelText: 'Note'),
              ),
              if (_error != null)
                Text(
                  _error!,
                  key: const Key('receive-error'),
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: _saving ? null : () => Navigator.of(context).pop(),
          child: const Text('Cancel'),
        ),
        FilledButton(
          key: const Key('receive-confirm'),
          onPressed: _saving ? null : _submit,
          child: const Text('Receive'),
        ),
      ],
    );
  }
}
