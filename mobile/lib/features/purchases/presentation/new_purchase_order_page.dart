import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../products/presentation/products_controller.dart';
import '../domain/purchase_order.dart';
import 'purchasing_controller.dart';

class _Line {
  _Line(this.variantId, this.label);
  final int variantId;
  final String label;
  int quantity = 1;
  int? unitCost;
}

/// New purchase order for [storeId]: supplier, lines by SKU / barcode with
/// quantity and unit cost. Saved as a draft; it is placed from the detail page.
class NewPurchaseOrderPage extends ConsumerStatefulWidget {
  const NewPurchaseOrderPage({super.key, required this.storeId});
  final int storeId;

  @override
  ConsumerState<NewPurchaseOrderPage> createState() =>
      _NewPurchaseOrderPageState();
}

class _NewPurchaseOrderPageState extends ConsumerState<NewPurchaseOrderPage> {
  final _code = TextEditingController();
  final _note = TextEditingController();
  final List<_Line> _lines = [];
  int? _supplierId;
  DateTime? _expected;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _code.dispose();
    _note.dispose();
    super.dispose();
  }

  int get _total =>
      _lines.fold(0, (a, l) => a + l.quantity * (l.unitCost ?? 0));

  Future<void> _addByCode() async {
    final code = _code.text.trim();
    if (code.isEmpty) return;
    setState(() => _error = null);
    try {
      final hit = await ref.read(productRepositoryProvider).lookupByCode(code);
      if (!hit.trackInventory) {
        setState(() => _error = '${hit.productName}: stock is not tracked');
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
            ),
          );
        }
        _code.clear();
      });
    } on ApiException catch (e) {
      setState(
        () =>
            _error = e.statusCode == 404 ? 'No product for "$code"' : e.message,
      );
    }
  }

  String? _date(DateTime? d) => d == null
      ? null
      : '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  Future<void> _save() async {
    if (_supplierId == null || _lines.isEmpty) {
      setState(() => _error = 'Choose a supplier and add at least one line');
      return;
    }
    if (_lines.any((l) => l.quantity <= 0 || l.unitCost == null)) {
      setState(() => _error = 'Every line needs a quantity and a unit cost');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final po = await ref
          .read(purchaseOrderActionsProvider)
          .create(
            widget.storeId,
            supplierId: _supplierId!,
            lines: [
              for (final l in _lines)
                PurchaseLineInput(l.variantId, l.quantity, l.unitCost!),
            ],
            expectedAt: _date(_expected),
            note: _note.text,
          );
      if (mounted) {
        context.pushReplacement('/purchase-orders/${widget.storeId}/${po.id}');
      }
    } on ApiException catch (e) {
      final first = e.errors.values
          .whereType<List<dynamic>>()
          .expand((v) => v)
          .firstOrNull;
      setState(() => _error = first?.toString() ?? e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final suppliers = ref.watch(activeSuppliersProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('New purchase order')),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: FilledButton(
            key: const Key('po-save'),
            onPressed: _busy ? null : _save,
            child: Text('Save draft · ${formatVnd(_total)}'),
          ),
        ),
      ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          suppliers.when(
            loading: () => const LinearProgressIndicator(),
            error: (e, _) =>
                Text(e is ApiException ? e.message : 'Cannot load suppliers'),
            data: (list) => DropdownButtonFormField<int>(
              key: const Key('po-supplier'),
              initialValue: _supplierId,
              decoration: const InputDecoration(labelText: 'Supplier'),
              items: [
                for (final s in list)
                  DropdownMenuItem(value: s.id, child: Text(s.name)),
              ],
              onChanged: (id) => setState(() => _supplierId = id),
            ),
          ),
          ListTile(
            contentPadding: EdgeInsets.zero,
            leading: const Icon(Icons.event_outlined),
            title: Text(
              _expected == null
                  ? 'Expected delivery (optional)'
                  : 'Expected ${_date(_expected)}',
            ),
            onTap: () async {
              final now = DateTime.now();
              final d = await showDatePicker(
                context: context,
                firstDate: now.subtract(const Duration(days: 30)),
                lastDate: now.add(const Duration(days: 365)),
                initialDate: _expected ?? now,
              );
              if (d != null) setState(() => _expected = d);
            },
          ),
          TextField(
            key: const Key('po-code'),
            controller: _code,
            decoration: InputDecoration(
              labelText: 'SKU or barcode',
              suffixIcon: IconButton(
                tooltip: 'Add',
                icon: const Icon(Icons.add),
                onPressed: _addByCode,
              ),
            ),
            textInputAction: TextInputAction.done,
            onSubmitted: (_) => _addByCode(),
          ),
          const SizedBox(height: 8),
          for (final line in _lines)
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Row(
                children: [
                  IconButton(
                    tooltip: 'Remove line',
                    icon: const Icon(Icons.close),
                    onPressed: () => setState(() => _lines.remove(line)),
                  ),
                  Expanded(child: Text(line.label)),
                  SizedBox(
                    width: 64,
                    child: TextFormField(
                      key: Key('po-qty-${line.variantId}'),
                      initialValue: '${line.quantity}',
                      keyboardType: TextInputType.number,
                      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                      textAlign: TextAlign.end,
                      decoration: const InputDecoration(labelText: 'Qty'),
                      onChanged: (v) =>
                          setState(() => line.quantity = int.tryParse(v) ?? 0),
                    ),
                  ),
                  const SizedBox(width: 8),
                  SizedBox(
                    width: 110,
                    child: TextFormField(
                      key: Key('po-cost-${line.variantId}'),
                      keyboardType: TextInputType.number,
                      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                      textAlign: TextAlign.end,
                      decoration: const InputDecoration(
                        labelText: 'Unit cost',
                        suffixText: '₫',
                      ),
                      onChanged: (v) =>
                          setState(() => line.unitCost = int.tryParse(v)),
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
              key: const Key('po-error'),
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
        ],
      ),
    );
  }
}
