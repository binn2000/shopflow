import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/stock_transfer.dart';
import 'transfers_controller.dart';
import 'transfers_page.dart';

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
      appBar: AppBar(title: Text(detail.valueOrNull?.code ?? 'Transfer')),
      body: detail.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => StateMessage(
          icon: Icons.error_outline,
          text: e is ApiException ? e.message : 'Something went wrong',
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
              if (t.sentBy != null) Text('Sent by ${t.sentBy}'),
              if (t.note != null) Text('Note: ${t.note}'),
              if (t.receiveNote != null)
                Text('Receiving note: ${t.receiveNote}'),
              const Divider(height: 24),
              for (final item in t.items)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  title: Text(item.name),
                  subtitle: Text(item.sku),
                  trailing: Text(
                    item.quantityReceived == null
                        ? 'Sent ${item.quantitySent}'
                        : 'Received ${item.quantityReceived}/${item.quantitySent}',
                    style: TextStyle(
                      color: (item.shortage ?? 0) > 0 ? Colors.red : null,
                    ),
                  ),
                ),
              const SizedBox(height: 16),
              if (open && t.to.id == storeId)
                FilledButton.icon(
                  icon: const Icon(Icons.inventory),
                  label: const Text('Receive'),
                  onPressed: () => showDialog<void>(
                    context: context,
                    builder: (_) =>
                        _ReceiveDialog(storeId: storeId, transfer: t),
                  ),
                ),
              if (open && t.from.id == storeId)
                OutlinedButton.icon(
                  icon: const Icon(Icons.cancel_outlined),
                  label: const Text('Cancel transfer'),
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
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Cancel transfer?'),
        content: const Text('All sent quantities go back into this store.'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Keep'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Cancel transfer'),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await ref.read(transferActionsProvider).cancel(storeId, t.id);
      messenger.showSnackBar(
        const SnackBar(content: Text('Transfer cancelled')),
      );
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
      title: const Text('Receive stock'),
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
                    helperText: 'Sent ${item.quantitySent}',
                  ),
                  validator: (v) {
                    final n = int.tryParse(v ?? '');
                    if (n == null) return 'Enter a quantity';
                    if (n > item.quantitySent) {
                      return 'Cannot exceed ${item.quantitySent}';
                    }
                    return null;
                  },
                ),
              TextField(
                controller: _note,
                maxLength: 500,
                decoration: const InputDecoration(labelText: 'Note'),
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
          child: const Text('Cancel'),
        ),
        FilledButton(
          onPressed: _saving ? null : _submit,
          child: const Text('Confirm receipt'),
        ),
      ],
    );
  }
}
