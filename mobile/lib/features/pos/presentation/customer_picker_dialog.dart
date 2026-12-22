import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../auth/presentation/auth_controller.dart';
import '../../customers/domain/customer.dart';
import '../../customers/presentation/customer_form_dialog.dart';
import '../../customers/presentation/customers_controller.dart';
import '../../offline/presentation/offline_controller.dart';
import '../../../core/l10n/locale_controller.dart';
import 'offline_customer_dialog.dart';

/// Find a customer by name / phone, or create one at the till (customers.create).
class CustomerPickerDialog extends ConsumerStatefulWidget {
  const CustomerPickerDialog({super.key});

  @override
  ConsumerState<CustomerPickerDialog> createState() =>
      _CustomerPickerDialogState();
}

class _CustomerPickerDialogState extends ConsumerState<CustomerPickerDialog> {
  final _query = TextEditingController();
  List<Customer> _results = const [];
  bool _loading = false;
  bool _offline = false;
  String? _error;

  @override
  void dispose() {
    _query.dispose();
    super.dispose();
  }

  Future<void> _search() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final page = await ref
          .read(customerRepositoryProvider)
          .list(query: _query.text);
      if (!mounted) return;
      setState(() {
        _results = page.items;
        _offline = false;
      });
    } on ApiException catch (e) {
      // No answer from the server: search the copy kept on this device (ADR-035).
      if (e.statusCode == null) {
        final local = await ref
            .read(offlineControllerProvider.notifier)
            .searchCustomersLocally(_query.text);
        if (!mounted) return;
        setState(() {
          _results = local;
          _offline = true;
        });
      } else if (mounted) {
        setState(() => _error = e.message);
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _create() async {
    // Ask the server first, so a connection lost since the last search is noticed.
    await _search();
    if (!mounted) return;
    if (_offline) return _createOffline();
    final created = await showDialog<Customer>(
      context: context,
      builder: (_) => CustomerFormDialog(
        onSubmit: ref.read(customerRepositoryProvider).create,
      ),
    );
    if (created != null && mounted) Navigator.of(context).pop(created);
  }

  Future<void> _createOffline() async {
    final typed = await showDialog<Customer>(
      context: context,
      builder: (_) => const OfflineCustomerDialog(),
    );
    if (typed == null || !mounted) return;
    // A number this device already knows is that customer.
    final known = await ref
        .read(offlineControllerProvider.notifier)
        .searchCustomersLocally(typed.phone!);
    if (!mounted) return;
    Navigator.of(
      context,
    ).pop(known.where((c) => c.phone == typed.phone).firstOrNull ?? typed);
  }

  @override
  Widget build(BuildContext context) {
    final canCreate =
        ref
            .watch(authControllerProvider)
            .valueOrNull
            ?.can('customers.create') ??
        false;
    return AlertDialog(
      title: Text(context.l10n.customerTitle),
      content: SizedBox(
        width: 400,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              key: const Key('customer-picker-search'),
              controller: _query,
              autofocus: true,
              decoration: InputDecoration(
                hintText: context.l10n.customerSearchHint,
                suffixIcon: IconButton(
                  icon: const Icon(Icons.search),
                  onPressed: _search,
                ),
              ),
              textInputAction: TextInputAction.search,
              onSubmitted: (_) => _search(),
            ),
            if (_loading) const LinearProgressIndicator(),
            if (_error != null) Text(_error!),
            if (_offline)
              Text(
                context.l10n.customerOfflineList,
                key: const Key('customer-offline-note'),
                style: Theme.of(context).textTheme.bodySmall,
              ),
            for (final c in _results)
              ListTile(
                title: Text(c.name),
                subtitle: Text(c.phone ?? c.email ?? ''),
                onTap: () => Navigator.of(context).pop(c),
              ),
          ],
        ),
      ),
      actions: [
        if (canCreate)
          TextButton.icon(
            icon: const Icon(Icons.person_add_alt),
            label: Text(context.l10n.customerNew),
            onPressed: _create,
          ),
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: Text(context.l10n.commonClose),
        ),
      ],
    );
  }
}
