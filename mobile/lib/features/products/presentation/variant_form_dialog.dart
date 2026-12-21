import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../domain/product_variant.dart';
import '../../../core/l10n/locale_controller.dart';

/// Create (variant == null) or edit a variant. API validation errors show under
/// the matching field; business-rule errors (e.g. default variant) show below.
class VariantFormDialog extends StatefulWidget {
  const VariantFormDialog({super.key, this.variant, required this.onSubmit});

  final ProductVariant? variant;
  final Future<void> Function(VariantInput input) onSubmit;

  @override
  State<VariantFormDialog> createState() => _VariantFormDialogState();
}

class _VariantFormDialogState extends State<VariantFormDialog> {
  final _formKey = GlobalKey<FormState>();
  late final ProductVariant? _v = widget.variant;
  late final _name = TextEditingController(text: _v?.name);
  late final _sku = TextEditingController(text: _v?.sku);
  late final _barcode = TextEditingController(text: _v?.barcode);
  late final _price = TextEditingController(text: _v?.price.toString());
  late final _cost = TextEditingController(text: _v?.costPrice?.toString());
  late bool _active = _v?.isActive ?? true;
  late bool _default = _v?.isDefault ?? false;
  bool _saving = false;
  String? _error;
  Map<String, dynamic> _fieldErrors = const {};

  @override
  void dispose() {
    for (final c in [_name, _sku, _barcode, _price, _cost]) {
      c.dispose();
    }
    super.dispose();
  }

  String? _apiError(String field) {
    final v = _fieldErrors[field];
    return v is List && v.isNotEmpty ? v.first.toString() : null;
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _saving = true;
      _error = null;
      _fieldErrors = const {};
    });
    try {
      final cost = parseVnd(_cost.text);
      await widget.onSubmit(
        VariantInput(
          name: _name.text,
          sku: _sku.text,
          barcode: _barcode.text,
          price: parseVnd(_price.text),
          costPrice: cost,
          clearCostPrice: cost == null,
          isActive: _active,
          // Only send is_default when it changes (the API refuses to unset it).
          isDefault: _default != (_v?.isDefault ?? false) ? _default : null,
        ),
      );
      if (mounted) Navigator.of(context).pop(true);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _fieldErrors = e.errors;
        // Show messages for fields without their own input (is_default / is_active).
        final other = [
          _apiError('is_default'),
          _apiError('is_active'),
        ].whereType<String>();
        _error = other.isNotEmpty
            ? other.first
            : (e.isValidation ? null : e.message);
      });
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final digits = [FilteringTextInputFormatter.digitsOnly];
    final isDefault = _v?.isDefault ?? false;
    return AlertDialog(
      title: Text(
        _v == null ? context.l10n.varNewTitle : context.l10n.varEditTitle,
      ),
      content: Form(
        key: _formKey,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextFormField(
                key: const Key('variant-name'),
                controller: _name,
                maxLength: 120,
                decoration: InputDecoration(
                  labelText: context.l10n.varName,
                  errorText: _apiError('name'),
                ),
                validator: (v) => (v == null || v.trim().isEmpty)
                    ? context.l10n.nameRequired
                    : null,
              ),
              TextFormField(
                key: const Key('variant-sku'),
                controller: _sku,
                maxLength: 64,
                decoration: InputDecoration(
                  labelText: 'SKU',
                  errorText: _apiError('sku'),
                ),
                validator: (v) => (v == null || v.trim().isEmpty)
                    ? context.l10n.skuRequired
                    : null,
              ),
              TextFormField(
                key: const Key('variant-barcode'),
                controller: _barcode,
                maxLength: 64,
                decoration: InputDecoration(
                  labelText: context.l10n.varBarcode,
                  errorText: _apiError('barcode'),
                ),
              ),
              TextFormField(
                key: const Key('variant-price'),
                controller: _price,
                keyboardType: TextInputType.number,
                inputFormatters: digits,
                decoration: InputDecoration(
                  labelText: context.l10n.varPrice,
                  errorText: _apiError('price'),
                ),
                validator: (v) => parseVnd(v ?? '') == null
                    ? context.l10n.priceRequired
                    : null,
              ),
              TextFormField(
                controller: _cost,
                keyboardType: TextInputType.number,
                inputFormatters: digits,
                decoration: InputDecoration(
                  labelText: context.l10n.prodCost,
                  errorText: _apiError('cost_price'),
                ),
              ),
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                title: Text(context.l10n.varDefault),
                subtitle: isDefault ? Text(context.l10n.varDefaultHint) : null,
                value: _default,
                // The current default cannot be unset (API rule).
                onChanged: isDefault
                    ? null
                    : (v) => setState(() => _default = v),
              ),
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                title: Text(context.l10n.supplierActive),
                value: _active,
                onChanged: (v) => setState(() => _active = v),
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
          child: Text(context.l10n.commonSave),
        ),
      ],
    );
  }
}
