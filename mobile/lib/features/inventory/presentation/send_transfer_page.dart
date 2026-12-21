import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../products/presentation/products_controller.dart';
import '../domain/stock_transfer.dart';
import 'transfers_controller.dart';
import '../../../core/l10n/locale_controller.dart';

class _Line {
  _Line(this.variantId, this.label, this.quantity);
  final int variantId;
  final String label;
  int quantity;
}

/// Send stock from [storeId]: pick a destination, add lines by SKU / barcode.
class SendTransferPage extends ConsumerStatefulWidget {
  const SendTransferPage({super.key, required this.storeId});
  final int storeId;

  @override
  ConsumerState<SendTransferPage> createState() => _SendTransferPageState();
}

class _SendTransferPageState extends ConsumerState<SendTransferPage> {
  final _code = TextEditingController();
  final _note = TextEditingController();
  final List<_Line> _lines = [];
  int? _toStoreId;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _code.dispose();
    _note.dispose();
    super.dispose();
  }

  Future<void> _addByCode() async {
    final code = _code.text.trim();
    if (code.isEmpty) return;
    setState(() => _error = null);
    try {
      final hit = await ref.read(productRepositoryProvider).lookupByCode(code);
      if (!hit.trackInventory) {
        setState(() => _error = context.l10n.poNotTracked(hit.productName));
        return;
      }
      setState(() {
        final existing = _lines
            .where((l) => l.variantId == hit.variant.id)
            .firstOrNull;
        if (existing != null) {
          existing.quantity++;
        } else {
          final v = hit.variant;
          _lines.add(
            _Line(
              v.id,
              v.name == 'Default'
                  ? '${hit.productName} (${v.sku})'
                  : '${hit.productName} · ${v.name} (${v.sku})',
              1,
            ),
          );
        }
        _code.clear();
      });
    } on ApiException catch (e) {
      setState(
        () => _error = e.statusCode == 404
            ? context.l10n.poNoProduct(code)
            : e.message,
      );
    }
  }

  Future<void> _send() async {
    if (_toStoreId == null || _lines.isEmpty) {
      setState(() => _error = context.l10n.sendChooseDestination);
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final t = await ref.read(transferActionsProvider).send(
        widget.storeId,
        _toStoreId!,
        [for (final l in _lines) TransferLine(l.variantId, l.quantity)],
        note: _note.text,
      );
      if (mounted) {
        context.pushReplacement('/transfers/${widget.storeId}/${t.id}');
      }
    } on ApiException catch (e) {
      final stock = e.errors['stock'];
      setState(() {
        _error = e.statusCode == 409 && stock is List
            ? stock
                  .map(
                    (s) => context.l10n.sendOnlyInStock(
                      '${(s as Map)['sku']}',
                      s['available'] as int,
                    ),
                  )
                  .join('\n')
            : e.message;
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final destinations = ref.watch(
      transferDestinationsProvider(widget.storeId),
    );
    return Scaffold(
      appBar: AppBar(title: Text(context.l10n.sendTitle)),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: FilledButton(
            onPressed: _busy ? null : _send,
            child: Text(context.l10n.sendSubmit),
          ),
        ),
      ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          destinations.when(
            loading: () => const LinearProgressIndicator(),
            error: (e, _) => Text(
              e is ApiException ? e.message : context.l10n.sendCannotLoadStores,
            ),
            data: (stores) => DropdownButtonFormField<int>(
              key: const Key('transfer-to'),
              initialValue: _toStoreId,
              decoration: InputDecoration(labelText: context.l10n.sendTo),
              items: [
                for (final s in stores)
                  DropdownMenuItem(value: s.id, child: Text(s.name)),
              ],
              onChanged: (id) => setState(() => _toStoreId = id),
            ),
          ),
          const SizedBox(height: 8),
          TextField(
            key: const Key('transfer-code'),
            controller: _code,
            decoration: InputDecoration(
              labelText: context.l10n.poSkuOrBarcode,
              suffixIcon: IconButton(
                tooltip: context.l10n.commonAdd,
                icon: const Icon(Icons.add),
                onPressed: _addByCode,
              ),
            ),
            textInputAction: TextInputAction.done,
            onSubmitted: (_) => _addByCode(),
          ),
          const SizedBox(height: 8),
          for (final line in _lines)
            ListTile(
              contentPadding: EdgeInsets.zero,
              title: Text(line.label),
              trailing: SizedBox(
                width: 72,
                child: TextFormField(
                  key: Key('line-${line.variantId}'),
                  initialValue: '${line.quantity}',
                  keyboardType: TextInputType.number,
                  inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                  textAlign: TextAlign.end,
                  onChanged: (v) => line.quantity = int.tryParse(v) ?? 0,
                ),
              ),
              leading: IconButton(
                tooltip: context.l10n.poRemoveLine,
                icon: const Icon(Icons.close),
                onPressed: () => setState(() => _lines.remove(line)),
              ),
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
    );
  }
}
