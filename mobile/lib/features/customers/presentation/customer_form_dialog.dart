import 'package:flutter/material.dart';

import '../../../core/network/api_exception.dart';
import '../domain/customer.dart';

/// Create (customer == null) or edit. Returns the saved customer via Navigator.pop
/// so the POS can reuse this dialog to add a customer at the till.
class CustomerFormDialog extends StatefulWidget {
  const CustomerFormDialog({super.key, this.customer, required this.onSubmit});

  final Customer? customer;
  final Future<Customer> Function(CustomerInput input) onSubmit;

  @override
  State<CustomerFormDialog> createState() => _CustomerFormDialogState();
}

class _CustomerFormDialogState extends State<CustomerFormDialog> {
  final _formKey = GlobalKey<FormState>();
  late final Customer? _c = widget.customer;
  late final _name = TextEditingController(text: _c?.name);
  late final _phone = TextEditingController(text: _c?.phone);
  late final _email = TextEditingController(text: _c?.email);
  late final _address = TextEditingController(text: _c?.address);
  late final _note = TextEditingController(text: _c?.note);
  bool _saving = false;
  String? _error;
  Map<String, dynamic> _fieldErrors = const {};

  @override
  void dispose() {
    for (final c in [_name, _phone, _email, _address, _note]) {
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
        CustomerInput(
          name: _name.text,
          phone: _phone.text,
          email: _email.text,
          address: _address.text,
          note: _note.text,
          isActive: _c?.isActive ?? true,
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

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text(_c == null ? 'New customer' : 'Edit customer'),
      content: Form(
        key: _formKey,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextFormField(
                key: const Key('customer-name'),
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
                key: const Key('customer-phone'),
                controller: _phone,
                keyboardType: TextInputType.phone,
                decoration: InputDecoration(
                  labelText: 'Phone',
                  errorText: _apiError('phone'),
                ),
              ),
              TextFormField(
                key: const Key('customer-email'),
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                decoration: InputDecoration(
                  labelText: 'Email',
                  errorText: _apiError('email'),
                ),
              ),
              TextFormField(
                controller: _address,
                maxLength: 255,
                decoration: InputDecoration(
                  labelText: 'Address',
                  errorText: _apiError('address'),
                ),
              ),
              TextFormField(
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
          child: const Text('Save'),
        ),
      ],
    );
  }
}
