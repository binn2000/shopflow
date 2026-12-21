import 'package:flutter/material.dart';

import '../../../core/network/api_exception.dart';
import '../domain/catalog.dart';
import 'catalog_list_page.dart' show CatalogKind;
import '../../../core/l10n/locale_controller.dart';

/// Create (item == null) or edit dialog for name / description / active.
/// [onSubmit] may throw ApiException; API validation errors show under fields.
class CatalogFormDialog extends StatefulWidget {
  const CatalogFormDialog({
    super.key,
    required this.kind,
    this.item,
    required this.onSubmit,
  });

  final CatalogKind kind;
  final CatalogItem? item;
  final Future<void> Function(CatalogInput input) onSubmit;

  @override
  State<CatalogFormDialog> createState() => _CatalogFormDialogState();
}

class _CatalogFormDialogState extends State<CatalogFormDialog> {
  final _formKey = GlobalKey<FormState>();
  late final _name = TextEditingController(text: widget.item?.name);
  late final _description = TextEditingController(
    text: widget.item?.description,
  );
  late bool _active = widget.item?.isActive ?? true;
  bool _saving = false;
  String? _error;
  Map<String, dynamic> _fieldErrors = const {};

  @override
  void dispose() {
    _name.dispose();
    _description.dispose();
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
      await widget.onSubmit(
        CatalogInput(
          name: _name.text,
          description: _description.text,
          isActive: _active,
        ),
      );
      if (mounted) Navigator.of(context).pop(true);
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

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text(
        widget.item == null
            ? widget.kind.newTitle(context.l10n)
            : widget.kind.editTitle(context.l10n),
      ),
      content: Form(
        key: _formKey,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextFormField(
              key: const Key('catalog-name'),
              controller: _name,
              autofocus: true,
              maxLength: 120,
              decoration: InputDecoration(
                labelText: context.l10n.commonName,
                errorText: _apiError('name'),
              ),
              validator: (v) => (v == null || v.trim().isEmpty)
                  ? context.l10n.nameRequired
                  : null,
            ),
            TextFormField(
              controller: _description,
              maxLength: 500,
              decoration: InputDecoration(
                labelText: context.l10n.commonDescription,
                errorText: _apiError('description'),
              ),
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
