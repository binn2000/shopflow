import 'package:flutter/material.dart';

import '../../../core/l10n/locale_controller.dart';
import '../../customers/domain/customer.dart';

/// A new customer while the server is out of reach (ADR-035): name and phone only. Nothing is stored here —
/// they travel with the sale, and the server creates them (or finds them by phone) when it arrives.
class OfflineCustomerDialog extends StatefulWidget {
  const OfflineCustomerDialog({super.key});

  @override
  State<OfflineCustomerDialog> createState() => _OfflineCustomerDialogState();
}

class _OfflineCustomerDialogState extends State<OfflineCustomerDialog> {
  final _formKey = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _phone = TextEditingController();

  @override
  void dispose() {
    _name.dispose();
    _phone.dispose();
    super.dispose();
  }

  void _submit() {
    if (!_formKey.currentState!.validate()) return;
    Navigator.of(context).pop(
      Customer.pending(
        name: _name.text.trim(),
        phone: Customer.normalizePhone(_phone.text),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text(context.l10n.custNewTitle),
      content: Form(
        key: _formKey,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                context.l10n.customerSavedWithSale,
                style: Theme.of(context).textTheme.bodySmall,
              ),
              TextFormField(
                key: const Key('offline-customer-name'),
                controller: _name,
                autofocus: true,
                maxLength: 120,
                decoration: InputDecoration(labelText: context.l10n.commonName),
                validator: (v) => (v == null || v.trim().isEmpty)
                    ? context.l10n.nameRequired
                    : null,
              ),
              TextFormField(
                key: const Key('offline-customer-phone'),
                controller: _phone,
                keyboardType: TextInputType.phone,
                decoration: InputDecoration(
                  labelText: context.l10n.supplierPhone,
                ),
                validator: (v) =>
                    Customer.isValidPhone(Customer.normalizePhone(v ?? ''))
                    ? null
                    : context.l10n.phoneInvalid,
              ),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: Text(context.l10n.commonCancel),
        ),
        FilledButton(
          key: const Key('offline-customer-save'),
          onPressed: _submit,
          child: Text(context.l10n.commonSave),
        ),
      ],
    );
  }
}
