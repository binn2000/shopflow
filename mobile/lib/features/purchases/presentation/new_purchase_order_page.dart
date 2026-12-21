import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../products/presentation/products_controller.dart';
import '../domain/purchase_order.dart';
import 'purchasing_controller.dart';
import '../../../core/l10n/locale_controller.dart';

class _Line {
  _Line(this.variantId, this.label);
  final int variantId;
  final String label;
  int quantity = 1;
  int? unitCost;
}

/// New purchase order for [storeId]: supplier, lines by SKU / barcode with
/// quantity and unit cost. Saved as a draft; it is placed from the detail page.
/// With [editing] (a draft) the same form changes that order instead.
class NewPurchaseOrderPage extends ConsumerStatefulWidget {
  const NewPurchaseOrderPage({super.key, required this.storeId, this.editing});
  final int storeId;
  final PurchaseOrder? editing;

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

  bool get _isEdit => widget.editing != null;

  @override
  void initState() {
    super.initState();
    final po = widget.editing;
    if (po == null) return;
    _supplierId = po.supplierId;
    _expected = po.expectedAt == null
        ? null
        : DateTime.tryParse(po.expectedAt!);
    _note.text = po.note ?? '';
    for (final i in po.items) {
      _lines.add(
        _Line(i.variantId, '${i.name} (${i.sku})')
          ..quantity = i.quantityOrdered
          ..unitCost = i.unitCost,
      );
    }
  }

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

  String? _date(DateTime? d) => d == null
      ? null
      : '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  Future<void> _save() async {
    if (_supplierId == null || _lines.isEmpty) {
      setState(() => _error = context.l10n.poChooseSupplier);
      return;
    }
    if (_lines.any((l) => l.quantity <= 0 || l.unitCost == null)) {
      setState(() => _error = context.l10n.poLineNeeds);
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final lines = [
        for (final l in _lines)
          PurchaseLineInput(l.variantId, l.quantity, l.unitCost!),
      ];
      final actions = ref.read(purchaseOrderActionsProvider);
      final po = _isEdit
          ? await actions.update(
              widget.storeId,
              widget.editing!.id,
              supplierId: _supplierId!,
              lines: lines,
              expectedAt: _date(_expected),
              note: _note.text,
            )
          : await actions.create(
              widget.storeId,
              supplierId: _supplierId!,
              lines: lines,
              expectedAt: _date(_expected),
              note: _note.text,
            );
      if (!mounted) return;
      final detail = '/purchase-orders/${widget.storeId}/${po.id}';
      final router = GoRouter.of(context);
      // An edit returns to the order it came from; a new order replaces this form.
      if (_isEdit && router.canPop()) {
        router.pop();
      } else if (_isEdit) {
        router.go(detail);
      } else {
        router.pushReplacement(detail);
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
      appBar: AppBar(
        title: Text(
          _isEdit ? context.l10n.poEditTitle : context.l10n.poNewTitle,
        ),
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: FilledButton(
            key: const Key('po-save'),
            onPressed: _busy ? null : _save,
            child: Text(
              _isEdit
                  ? context.l10n.poSaveChanges(formatVnd(_total))
                  : context.l10n.poSaveDraftAmount(formatVnd(_total)),
            ),
          ),
        ),
      ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          suppliers.when(
            loading: () => const LinearProgressIndicator(),
            error: (e, _) => Text(
              e is ApiException
                  ? e.message
                  : context.l10n.poCannotLoadSuppliers,
            ),
            data: (list) => DropdownButtonFormField<int>(
              key: const Key('po-supplier'),
              initialValue: _supplierId,
              decoration: InputDecoration(labelText: context.l10n.poSupplier),
              items: [
                for (final s in list)
                  DropdownMenuItem(value: s.id, child: Text(s.name)),
                if (widget.editing != null &&
                    list.every((s) => s.id != widget.editing!.supplierId))
                  DropdownMenuItem(
                    value: widget.editing!.supplierId,
                    child: Text(widget.editing!.supplierName),
                  ),
              ],
              onChanged: (id) => setState(() => _supplierId = id),
            ),
          ),
          ListTile(
            contentPadding: EdgeInsets.zero,
            leading: const Icon(Icons.event_outlined),
            title: Text(
              _expected == null
                  ? context.l10n.poExpectedOptional
                  : context.l10n.poExpected(_date(_expected)!),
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
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Row(
                children: [
                  IconButton(
                    tooltip: context.l10n.poRemoveLine,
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
                      decoration: InputDecoration(
                        labelText: context.l10n.commonQty,
                      ),
                      onChanged: (v) =>
                          setState(() => line.quantity = int.tryParse(v) ?? 0),
                    ),
                  ),
                  const SizedBox(width: 8),
                  SizedBox(
                    width: 110,
                    child: TextFormField(
                      key: Key('po-cost-${line.variantId}'),
                      initialValue: line.unitCost?.toString(),
                      keyboardType: TextInputType.number,
                      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                      textAlign: TextAlign.end,
                      decoration: InputDecoration(
                        labelText: context.l10n.commonUnitCost,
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
            decoration: InputDecoration(labelText: context.l10n.commonNote),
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

/// Loads a purchase order and edits it while it is still a draft.
class EditPurchaseOrderPage extends ConsumerWidget {
  const EditPurchaseOrderPage({
    super.key,
    required this.storeId,
    required this.orderId,
  });

  final int storeId;
  final int orderId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final order = ref.watch(
      purchaseOrderDetailProvider((storeId: storeId, id: orderId)),
    );
    return order.when(
      loading: () => Scaffold(
        appBar: AppBar(title: Text(context.l10n.poEditTitle)),
        body: const Center(child: CircularProgressIndicator()),
      ),
      error: (e, _) => Scaffold(
        appBar: AppBar(title: Text(context.l10n.poEditTitle)),
        body: Center(
          child: Text(
            e is ApiException
                ? e.message
                : context.l10n.commonSomethingWentWrong,
          ),
        ),
      ),
      data: (po) => po.status == PurchaseOrderStatus.draft
          ? NewPurchaseOrderPage(storeId: storeId, editing: po)
          : Scaffold(
              appBar: AppBar(title: Text(context.l10n.poEditTitle)),
              body: Center(child: Text(context.l10n.poOnlyDraft)),
            ),
    );
  }
}
