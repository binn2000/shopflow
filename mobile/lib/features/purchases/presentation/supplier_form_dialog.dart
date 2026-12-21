import 'package:flutter/material.dart';

import '../../../core/network/api_exception.dart';
import '../domain/supplier.dart';
import '../../../core/l10n/locale_controller.dart';

/// Create (supplier == null) or edit; pops the saved supplier.
class SupplierFormDialog extends StatefulWidget {
  const SupplierFormDialog({super.key, this.supplier, required this.onSubmit});

  final Supplier? supplier;
  final Future<Supplier> Function(SupplierInput input) onSubmit;

  @override
  State<SupplierFormDialog> createState() => _SupplierFormDialogState();
}

class _SupplierFormDialogState extends State<SupplierFormDialog> {
  final _formKey = GlobalKey<FormState>();
  late final Supplier? _s = widget.supplier;
  late final _name = TextEditingController(text: _s?.name);
  late final _contact = TextEditingController(text: _s?.contactName);
  late final _phone = TextEditingController(text: _s?.phone);
  late final _email = TextEditingController(text: _s?.email);
  late final _taxCode = TextEditingController(text: _s?.taxCode);
  late final _address = TextEditingController(text: _s?.address);
  late final _note = TextEditingController(text: _s?.note);
  late bool _active = _s?.isActive ?? true;
  bool _saving = false;
  String? _error;
  Map<String, dynamic> _fieldErrors = const {};

  @override
  void dispose() {
    for (final c in [
      _name,
      _contact,
      _phone,
      _email,
      _taxCode,
      _address,
      _note,
    ]) {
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
      final saved = await widget.onSubmit(
        SupplierInput(
          name: _name.text,
          contactName: _contact.text,
          phone: _phone.text,
          email: _email.text,
          taxCode: _taxCode.text,
          address: _address.text,
          note: _note.text,
          isActive: _active,
        ),
      );
      if (mounted) Navigator.of(context).pop(saved);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _fieldErrors = e.errors;
        _error = e.isValidation ? null : e.message;
      });
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Widget _field(
    String key,
    TextEditingController c,
    String label, {
    int? maxLength,
    TextInputType? type,
    bool required = false,
  }) => TextFormField(
    key: Key('supplier-$key'),
    controller: c,
    maxLength: maxLength,
    keyboardType: type,
    decoration: InputDecoration(labelText: label, errorText: _apiError(key)),
    validator: required
        ? (v) => (v == null || v.trim().isEmpty)
              ? context.l10n.supplierRequired(label)
              : null
        : null,
  );

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text(
        _s == null
            ? context.l10n.supplierNewTitle
            : context.l10n.supplierEditTitle,
      ),
      content: Form(
        key: _formKey,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              _field(
                'name',
                _name,
                context.l10n.commonName,
                maxLength: 160,
                required: true,
              ),
              _field(
                'contact_name',
                _contact,
                context.l10n.supplierContact,
                maxLength: 120,
              ),
              _field(
                'phone',
                _phone,
                context.l10n.supplierPhone,
                type: TextInputType.phone,
              ),
              _field(
                'email',
                _email,
                context.l10n.commonEmail,
                type: TextInputType.emailAddress,
              ),
              _field(
                'tax_code',
                _taxCode,
                context.l10n.supplierTaxCode,
                maxLength: 32,
              ),
              _field(
                'address',
                _address,
                context.l10n.supplierAddress,
                maxLength: 255,
              ),
              _field('note', _note, context.l10n.commonNote, maxLength: 500),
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
          onPressed: _saving ? null : () => Navigator.of(context).pop(),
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
