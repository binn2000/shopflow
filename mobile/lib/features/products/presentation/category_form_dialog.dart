import 'package:flutter/material.dart';

import '../../../core/network/api_exception.dart';
import '../domain/category.dart';

/// Create (category == null) or edit dialog. [onSubmit] may throw ApiException;
/// validation errors from the API are shown under the matching field.
class CategoryFormDialog extends StatefulWidget {
  const CategoryFormDialog({super.key, this.category, required this.onSubmit});

  final Category? category;
  final Future<void> Function(CategoryInput input) onSubmit;

  @override
  State<CategoryFormDialog> createState() => _CategoryFormDialogState();
}

class _CategoryFormDialogState extends State<CategoryFormDialog> {
  final _formKey = GlobalKey<FormState>();
  late final _name = TextEditingController(text: widget.category?.name);
  late final _description = TextEditingController(
    text: widget.category?.description,
  );
  late bool _active = widget.category?.isActive ?? true;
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
        CategoryInput(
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
      title: Text(widget.category == null ? 'New category' : 'Edit category'),
      content: Form(
        key: _formKey,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextFormField(
              key: const Key('category-name'),
              controller: _name,
              autofocus: true,
              maxLength: 120,
              decoration: InputDecoration(
                labelText: 'Name',
                errorText: _apiError('name'),
              ),
              validator: (v) =>
                  (v == null || v.trim().isEmpty) ? 'Name is required' : null,
            ),
            TextFormField(
              controller: _description,
              maxLength: 500,
              decoration: InputDecoration(
                labelText: 'Description',
                errorText: _apiError('description'),
              ),
            ),
            SwitchListTile(
              contentPadding: EdgeInsets.zero,
              title: const Text('Active'),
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
          child: const Text('Cancel'),
        ),
        FilledButton(
          onPressed: _saving ? null : _submit,
          child: const Text('Save'),
        ),
      ],
    );
  }
}
