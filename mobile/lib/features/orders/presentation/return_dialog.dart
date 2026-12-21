import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../../core/utils/uuid.dart';
import '../domain/order.dart';
import 'orders_controller.dart';
import '../../../core/l10n/locale_controller.dart';

/// Partial return (ADR-027): how many units of each line come back, why, how the refund is paid and
/// whether the goods go back on the shelf. The server works out the refund; the dialog closes with the
/// created [OrderReturn]. The request carries one Idempotency-Key per dialog, so a retry after a timeout
/// can never refund twice.
class ReturnDialog extends ConsumerStatefulWidget {
  const ReturnDialog({super.key, required this.order});
  final Order order;

  @override
  ConsumerState<ReturnDialog> createState() => _ReturnDialogState();
}

class _ReturnDialogState extends ConsumerState<ReturnDialog> {
  final _key = uuidV4();
  final _reason = TextEditingController();
  final Map<int, int> _qty = {};

  /// The money goes back the way it came: only methods this order was paid with (ADR-029).
  late final List<PaymentMethod> _methods = () {
    final used = {
      for (final p in widget.order.payments)
        if (!p.refunded) p.method,
    }.toList();
    return used.isEmpty ? PaymentMethod.values : used;
  }();
  late PaymentMethod _method = _methods.first;
  bool _restock = true;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  bool get _canSubmit =>
      !_busy && _reason.text.trim().isNotEmpty && _qty.values.any((q) => q > 0);

  void _step(OrderItem item, int delta) => setState(() {
    final next = ((_qty[item.id] ?? 0) + delta).clamp(0, item.returnable);
    _qty[item.id] = next;
  });

  Future<void> _submit() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final result = await ref
          .read(orderActionsProvider)
          .returnItems(
            widget.order.storeId,
            widget.order.id,
            lines: [
              for (final e in _qty.entries)
                if (e.value > 0)
                  ReturnLineInput(orderItemId: e.key, quantity: e.value),
            ],
            reason: _reason.text.trim(),
            refundMethod: _method,
            restock: _restock,
            key: _key,
          );
      if (mounted) Navigator.of(context).pop<OrderReturn>(result);
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _error = e.statusCode == null
              ? context.l10n.returnRetrySafe(e.message)
              : (e.errors.values
                        .whereType<List<dynamic>>()
                        .expand((v) => v)
                        .firstOrNull
                        ?.toString() ??
                    e.message);
        });
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final items = widget.order.items.where((i) => i.returnable > 0).toList();
    return AlertDialog(
      title: Text(context.l10n.returnTitle),
      content: SizedBox(
        width: 420,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              for (final i in items)
                ListTile(
                  key: ValueKey('return-item-${i.id}'),
                  contentPadding: EdgeInsets.zero,
                  title: Text(i.displayName),
                  subtitle: Text(
                    '${formatVnd(i.unitPrice)} × ${i.quantity}'
                    '${i.returnedQuantity > 0 ? ' · ${context.l10n.returnAlreadyReturned(i.returnedQuantity)}' : ''}',
                  ),
                  trailing: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      IconButton(
                        key: ValueKey('return-minus-${i.id}'),
                        icon: const Icon(Icons.remove_circle_outline),
                        onPressed: (_qty[i.id] ?? 0) > 0
                            ? () => _step(i, -1)
                            : null,
                      ),
                      Text(
                        '${_qty[i.id] ?? 0}',
                        key: ValueKey('return-qty-${i.id}'),
                      ),
                      IconButton(
                        key: ValueKey('return-plus-${i.id}'),
                        icon: const Icon(Icons.add_circle_outline),
                        onPressed: (_qty[i.id] ?? 0) < i.returnable
                            ? () => _step(i, 1)
                            : null,
                      ),
                    ],
                  ),
                ),
              DropdownButtonFormField<PaymentMethod>(
                key: const Key('return-method'),
                initialValue: _method,
                decoration: InputDecoration(
                  labelText: context.l10n.returnRefundPaidBy,
                ),
                items: [
                  for (final m in _methods)
                    DropdownMenuItem(
                      value: m,
                      child: Text(m.localized(context.l10n)),
                    ),
                ],
                onChanged: (m) => setState(() => _method = m ?? _method),
              ),
              SwitchListTile(
                key: const Key('return-restock'),
                contentPadding: EdgeInsets.zero,
                title: Text(context.l10n.returnRestock),
                subtitle: Text(context.l10n.returnRestockHint),
                value: _restock,
                onChanged: (v) => setState(() => _restock = v),
              ),
              TextField(
                key: const Key('return-reason'),
                controller: _reason,
                maxLength: 500,
                decoration: InputDecoration(
                  labelText: context.l10n.commonReason,
                ),
                onChanged: (_) => setState(() {}),
              ),
              if (_error != null)
                Text(
                  _error!,
                  key: const Key('return-error'),
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: _busy ? null : () => Navigator.of(context).pop(),
          child: Text(context.l10n.commonCancel),
        ),
        FilledButton(
          key: const Key('return-confirm'),
          onPressed: _canSubmit ? _submit : null,
          child: Text(context.l10n.returnSubmit),
        ),
      ],
    );
  }
}
