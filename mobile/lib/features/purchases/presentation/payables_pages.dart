import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../../orders/presentation/orders_page.dart' show formatDateTime;
import '../domain/payables.dart';
import 'purchasing_controller.dart';

/// What the company owes each supplier (`payables.view`). Tap a supplier for the account and to pay.
class PayablesPage extends ConsumerWidget {
  const PayablesPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final overview = ref.watch(payablesOverviewProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('Supplier payables')),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(payablesOverviewProvider.future),
        child: overview.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (e, _) => StateMessage(
            icon: Icons.error_outline,
            text: e is ApiException ? e.message : 'Something went wrong',
            actionLabel: 'Retry',
            onAction: () => ref.invalidate(payablesOverviewProvider),
          ),
          data: (o) => o.suppliers.isEmpty
              ? const StateMessage(
                  icon: Icons.account_balance_wallet_outlined,
                  text: 'No goods have been received from suppliers yet',
                )
              : ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  children: [
                    ListTile(
                      title: const Text('Total owed'),
                      trailing: Text(
                        formatVnd(o.totalOwed),
                        key: const Key('payables-total'),
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                    ),
                    const Divider(height: 1),
                    for (final s in o.suppliers)
                      ListTile(
                        key: ValueKey('payable-${s.supplierId}'),
                        title: Text(s.name),
                        subtitle: Text(
                          'Received ${formatVnd(s.received)} · paid ${formatVnd(s.paid)}'
                          '${s.returned > 0 ? ' · returned ${formatVnd(s.returned)}' : ''}',
                        ),
                        trailing: Text(
                          formatVnd(s.balance),
                          style: TextStyle(
                            fontWeight: FontWeight.w600,
                            color: s.balance > 0 ? Colors.red.shade700 : null,
                          ),
                        ),
                        onTap: () => context.push('/payables/${s.supplierId}'),
                      ),
                  ],
                ),
        ),
      ),
    );
  }
}

/// One supplier's account: the figures, the ledger and — with `payables.pay` — a payment button.
class SupplierAccountPage extends ConsumerWidget {
  const SupplierAccountPage({super.key, required this.supplierId});
  final int supplierId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final account = ref.watch(supplierAccountProvider(supplierId));
    final canPay =
        ref.watch(authControllerProvider).valueOrNull?.can('payables.pay') ??
        false;

    return Scaffold(
      appBar: AppBar(title: Text(account.valueOrNull?.name ?? 'Supplier')),
      body: account.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => StateMessage(
          icon: Icons.error_outline,
          text: e is ApiException ? e.message : 'Something went wrong',
          actionLabel: 'Retry',
          onAction: () => ref.invalidate(supplierAccountProvider(supplierId)),
        ),
        data: (a) => ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  children: [
                    _row(context, 'Goods received', a.received),
                    _row(context, 'Goods returned', -a.returned),
                    _row(context, 'Paid', -a.paid),
                    const Divider(),
                    _row(
                      context,
                      'Owed',
                      a.balance,
                      bold: true,
                      key: const Key('account-balance'),
                    ),
                  ],
                ),
              ),
            ),
            if (canPay && a.balance > 0)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 8),
                child: FilledButton.icon(
                  key: const Key('account-pay'),
                  icon: const Icon(Icons.payments_outlined),
                  label: const Text('Record payment'),
                  onPressed: () => showDialog<bool>(
                    context: context,
                    builder: (_) => PayDialog(
                      supplierId: supplierId,
                      supplierName: a.name,
                      owed: a.balance,
                    ),
                  ),
                ),
              ),
            const SizedBox(height: 8),
            Text('Ledger', style: Theme.of(context).textTheme.titleSmall),
            if (a.ledger.isEmpty) const Text('Nothing yet'),
            for (final e in a.ledger)
              ListTile(
                key: ValueKey('ledger-${e.type.value}-${e.id}'),
                contentPadding: EdgeInsets.zero,
                dense: true,
                title: Text('${e.type.label} · ${e.code}'),
                subtitle: Text(
                  [
                    formatDateTime(e.date),
                    ?e.purchaseOrderCode,
                    if (e.note != null && e.note!.isNotEmpty) e.note!,
                  ].join(' · '),
                ),
                trailing: Text(
                  e.amount < 0
                      ? '− ${formatVnd(-e.amount)}'
                      : formatVnd(e.amount),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _row(
    BuildContext context,
    String label,
    int amount, {
    bool bold = false,
    Key? key,
  }) {
    final style = bold ? Theme.of(context).textTheme.titleMedium : null;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 2),
      child: Row(
        children: [
          Expanded(child: Text(label, style: style)),
          Text(
            amount < 0 ? '− ${formatVnd(-amount)}' : formatVnd(amount),
            key: key,
            style: style,
          ),
        ],
      ),
    );
  }
}

/// Amount (never more than is owed), how it was paid, an optional reference and note.
class PayDialog extends ConsumerStatefulWidget {
  const PayDialog({
    super.key,
    required this.supplierId,
    required this.supplierName,
    required this.owed,
  });

  final int supplierId;
  final String supplierName;
  final int owed;

  @override
  ConsumerState<PayDialog> createState() => _PayDialogState();
}

class _PayDialogState extends ConsumerState<PayDialog> {
  late final _amount = TextEditingController(text: '${widget.owed}');
  final _reference = TextEditingController();
  final _note = TextEditingController();
  String _method = 'bank_transfer';
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _amount.dispose();
    _reference.dispose();
    _note.dispose();
    super.dispose();
  }

  int get _value => int.tryParse(_amount.text) ?? 0;

  Future<void> _submit() async {
    if (_value <= 0 || _value > widget.owed) {
      setState(
        () => _error = 'Enter an amount up to ${formatVnd(widget.owed)}',
      );
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await paySupplier(
        ref,
        widget.supplierId,
        SupplierPaymentInput(
          amount: _value,
          method: _method,
          reference: _reference.text,
          note: _note.text,
        ),
      );
      if (mounted) Navigator.of(context).pop(true);
    } on ApiException catch (e) {
      if (mounted) {
        setState(
          () => _error =
              e.errors.values
                  .whereType<List<dynamic>>()
                  .expand((v) => v)
                  .firstOrNull
                  ?.toString() ??
              e.message,
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text('Pay ${widget.supplierName}'),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              key: const Key('pay-amount'),
              controller: _amount,
              keyboardType: TextInputType.number,
              inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              decoration: InputDecoration(
                labelText: 'Amount',
                suffixText: '₫',
                helperText: 'Owed ${formatVnd(widget.owed)}',
              ),
            ),
            DropdownButtonFormField<String>(
              key: const Key('pay-method'),
              initialValue: _method,
              decoration: const InputDecoration(labelText: 'Paid by'),
              items: const [
                DropdownMenuItem(
                  value: 'bank_transfer',
                  child: Text('Bank transfer'),
                ),
                DropdownMenuItem(value: 'cash', child: Text('Cash')),
              ],
              onChanged: (v) => setState(() => _method = v ?? _method),
            ),
            TextField(
              key: const Key('pay-reference'),
              controller: _reference,
              maxLength: 100,
              decoration: const InputDecoration(labelText: 'Reference'),
            ),
            TextField(
              key: const Key('pay-note'),
              controller: _note,
              maxLength: 500,
              decoration: const InputDecoration(labelText: 'Note'),
            ),
            if (_error != null)
              Text(
                _error!,
                key: const Key('pay-error'),
                style: TextStyle(color: Theme.of(context).colorScheme.error),
              ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: _busy ? null : () => Navigator.of(context).pop(false),
          child: const Text('Cancel'),
        ),
        FilledButton(
          key: const Key('pay-confirm'),
          onPressed: _busy ? null : _submit,
          child: const Text('Pay'),
        ),
      ],
    );
  }
}
