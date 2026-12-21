import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/network/api_exception.dart';
import '../../../l10n/app_localizations.dart';
import '../domain/stock_adjustment.dart';
import '../../../core/l10n/locale_controller.dart';

enum _Mode { add, remove, count }

/// Quick single-variant adjustment: add, remove, or set the counted quantity.
/// [onSubmit] may throw ApiException (409 insufficient stock / 422).
class AdjustStockDialog extends StatefulWidget {
  const AdjustStockDialog({
    super.key,
    required this.variantId,
    required this.title,
    required this.currentQuantity,
    required this.onSubmit,
  });

  final int variantId;
  final String title;
  final int currentQuantity;
  final Future<void> Function(AdjustmentInput input) onSubmit;

  @override
  State<AdjustStockDialog> createState() => _AdjustStockDialogState();
}

class _AdjustStockDialogState extends State<AdjustStockDialog> {
  final _formKey = GlobalKey<FormState>();
  final _qty = TextEditingController();
  final _note = TextEditingController();
  _Mode _mode = _Mode.add;
  AdjustmentReason _reason = AdjustmentReason.found;
  bool _saving = false;
  String? _error;

  @override
  void dispose() {
    _qty.dispose();
    _note.dispose();
    super.dispose();
  }

  void _setMode(_Mode m) => setState(() {
    _mode = m;
    _reason = switch (m) {
      _Mode.add => AdjustmentReason.found,
      _Mode.remove => AdjustmentReason.damage,
      _Mode.count => AdjustmentReason.count,
    };
  });

  /// Projected stock shown under the field (null when input is empty).
  int? get _after {
    final n = int.tryParse(_qty.text);
    if (n == null) return null;
    return switch (_mode) {
      _Mode.add => widget.currentQuantity + n,
      _Mode.remove => widget.currentQuantity - n,
      _Mode.count => n,
    };
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    final n = int.parse(_qty.text);
    final line = switch (_mode) {
      _Mode.add => AdjustmentLine.change(widget.variantId, n),
      _Mode.remove => AdjustmentLine.change(widget.variantId, -n),
      _Mode.count => AdjustmentLine.count(widget.variantId, n),
    };
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await widget.onSubmit(
        AdjustmentInput(reason: _reason, lines: [line], note: _note.text),
      );
      if (mounted) Navigator.of(context).pop(true);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = _message(e, context.l10n));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  String _message(ApiException e, AppLocalizations l10n) {
    final stock = e.errors['stock'];
    if (e.statusCode == 409 && stock is List && stock.isNotEmpty) {
      final s = stock.first as Map<String, dynamic>;
      return l10n.adjustOnlyInStock(s['available'] as int);
    }
    final first = e.errors.values
        .whereType<List<dynamic>>()
        .expand((v) => v)
        .firstOrNull;
    return first?.toString() ?? e.message;
  }

  @override
  Widget build(BuildContext context) {
    final after = _after;
    return AlertDialog(
      title: Text(widget.title),
      content: Form(
        key: _formKey,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(context.l10n.adjustInStock(widget.currentQuantity)),
              const SizedBox(height: 12),
              SegmentedButton<_Mode>(
                segments: [
                  ButtonSegment(
                    value: _Mode.add,
                    label: Text(context.l10n.adjustModeAdd),
                  ),
                  ButtonSegment(
                    value: _Mode.remove,
                    label: Text(context.l10n.adjustModeRemove),
                  ),
                  ButtonSegment(
                    value: _Mode.count,
                    label: Text(context.l10n.adjustModeCount),
                  ),
                ],
                selected: {_mode},
                onSelectionChanged: (s) => _setMode(s.first),
              ),
              TextFormField(
                key: const Key('adjust-qty'),
                controller: _qty,
                autofocus: true,
                keyboardType: TextInputType.number,
                inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                decoration: InputDecoration(
                  labelText: _mode == _Mode.count
                      ? context.l10n.adjustCountedQty
                      : context.l10n.adjustQuantity,
                  helperText: after == null
                      ? null
                      : context.l10n.adjustAfter(after),
                ),
                onChanged: (_) => setState(() {}),
                validator: (v) {
                  final n = int.tryParse(v ?? '');
                  if (n == null) return context.l10n.adjustEnterQty;
                  if (_mode != _Mode.count && n == 0) {
                    return context.l10n.adjustGreaterThanZero;
                  }
                  if (_mode == _Mode.count && n == widget.currentQuantity) {
                    return context.l10n.adjustSameAsCurrent;
                  }
                  return null;
                },
              ),
              DropdownButtonFormField<AdjustmentReason>(
                key: const Key('adjust-reason'),
                initialValue: _reason,
                decoration: InputDecoration(
                  labelText: context.l10n.commonReason,
                ),
                items: [
                  for (final r in AdjustmentReason.values)
                    DropdownMenuItem(
                      value: r,
                      child: Text(r.localized(context.l10n)),
                    ),
                ],
                onChanged: (r) => setState(() => _reason = r ?? _reason),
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
          onPressed: _saving ? null : () => Navigator.of(context).pop(false),
          child: Text(context.l10n.commonCancel),
        ),
        FilledButton(
          onPressed: _saving ? null : _submit,
          child: Text(context.l10n.commonApply),
        ),
      ],
    );
  }
}
