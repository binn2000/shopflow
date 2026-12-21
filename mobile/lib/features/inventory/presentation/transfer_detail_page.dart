import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/stock_transfer.dart';
import 'transfers_controller.dart';
import 'transfers_page.dart';
import '../../../core/l10n/locale_controller.dart';

/// Transfer detail seen from [storeId]. Destination can receive, source can cancel
/// (the API enforces the same rules).
class TransferDetailPage extends ConsumerWidget {
  const TransferDetailPage({
    super.key,
    required this.storeId,
    required this.transferId,
  });

  final int storeId;
  final int transferId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final key = (storeId: storeId, id: transferId);
    final detail = ref.watch(transferDetailProvider(key));
    final canAdjust =
        ref
            .watch(authControllerProvider)
            .valueOrNull
            ?.can('inventory.adjust') ??
        false;

    return Scaffold(
      appBar: AppBar(
        title: Text(detail.valueOrNull?.code ?? context.l10n.transferTitle),
      ),
      body: detail.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => StateMessage(
          icon: Icons.error_outline,
          text: e is ApiException
              ? e.message
              : context.l10n.commonSomethingWentWrong,
        ),
        data: (t) {
          final open = t.status == TransferStatus.inTransit && canAdjust;
          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      '${t.from.name} → ${t.to.name}',
                      style: Theme.of(context).textTheme.titleMedium,
                    ),
                  ),
                  TransferStatusChip(t.status),
                ],
              ),
              if (t.sentBy != null)
                Text(context.l10n.transferSentBy(t.sentBy!)),
              if (t.note != null) Text(context.l10n.poNoteLine(t.note!)),
              if (t.receiveNote != null)
                Text(context.l10n.transferReceivingNote(t.receiveNote!)),
              const Divider(height: 24),
              for (final item in t.items)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  title: Text(item.name),
                  subtitle: Text(item.sku),
                  trailing: Text(
                    item.quantityReceived == null
                        ? context.l10n.transferLineSent(item.quantitySent)
                        : context.l10n.transferLineReceived(
                            item.quantityReceived!,
                            item.quantitySent,
                          ),
                    style: TextStyle(
                      color: (item.shortage ?? 0) > 0 ? Colors.red : null,
                    ),
                  ),
                ),
              const SizedBox(height: 16),
              if (open && t.to.id == storeId)
                FilledButton.icon(
                  icon: const Icon(Icons.inventory),
                  label: Text(context.l10n.transferReceive),
                  onPressed: () => showDialog<void>(
                    context: context,
                    builder: (_) =>
                        _ReceiveDialog(storeId: storeId, transfer: t),
                  ),
                ),
              if (open && t.from.id == storeId)
                OutlinedButton.icon(
                  icon: const Icon(Icons.cancel_outlined),
                  label: Text(context.l10n.transferCancel),
                  onPressed: () => _cancel(context, ref, t),
                ),
            ],
          );
        },
      ),
    );
  }

  Future<void> _cancel(
    BuildContext context,
    WidgetRef ref,
    StockTransfer t,
  ) async {
    final messenger = ScaffoldMessenger.of(context);
    final l10n = context.l10n;
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(ctx.l10n.transferCancelQuestion),
        content: Text(ctx.l10n.transferCancelExplain),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: Text(ctx.l10n.orderKeep),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: Text(ctx.l10n.transferCancel),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await ref.read(transferActionsProvider).cancel(storeId, t.id);
      messenger.showSnackBar(SnackBar(content: Text(l10n.transferCancelled)));
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
  }
}

class _ReceiveDialog extends ConsumerStatefulWidget {
  const _ReceiveDialog({required this.storeId, required this.transfer});
  final int storeId;
  final StockTransfer transfer;

  @override
  ConsumerState<_ReceiveDialog> createState() => _ReceiveDialogState();
}

class _ReceiveDialogState extends ConsumerState<_ReceiveDialog> {
  final _formKey = GlobalKey<FormState>();
  late final Map<int, TextEditingController> _qty = {
    for (final i in widget.transfer.items)
      i.variantId: TextEditingController(text: '${i.quantitySent}'),
  };
  final _note = TextEditingController();
  bool _saving = false;
  String? _error;

  @override
  void dispose() {
    for (final c in [..._qty.values, _note]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await ref
          .read(transferActionsProvider)
          .receive(
            widget.storeId,
            widget.transfer.id,
            received: {
              for (final e in _qty.entries) e.key: int.parse(e.value.text),
            },
            note: _note.text,
          );
      if (mounted) Navigator.of(context).pop();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text(context.l10n.transferReceiveTitle),
      content: Form(
        key: _formKey,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              for (final item in widget.transfer.items)
                TextFormField(
                  key: Key('receive-${item.variantId}'),
                  controller: _qty[item.variantId],
                  keyboardType: TextInputType.number,
                  inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                  decoration: InputDecoration(
                    labelText: item.name,
                    helperText: context.l10n.transferLineSent(
                      item.quantitySent,
                    ),
                  ),
                  validator: (v) {
                    final n = int.tryParse(v ?? '');
                    if (n == null) return context.l10n.adjustEnterQty;
                    if (n > item.quantitySent) {
                      return context.l10n.transferCannotExceed(
                        item.quantitySent,
                      );
                    }
                    return null;
                  },
                ),
              TextField(
                controller: _note,
                maxLength: 500,
                decoration: InputDecoration(labelText: context.l10n.commonNote),
              ),
              if (_error != null)
                Text(
                  _error!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: _saving ? null : () => Navigator.of(context).pop(),
          child: Text(context.l10n.commonCancel),
        ),
        FilledButton(
          onPressed: _saving ? null : _submit,
          child: Text(context.l10n.transferConfirmReceipt),
        ),
      ],
    );
  }
}
