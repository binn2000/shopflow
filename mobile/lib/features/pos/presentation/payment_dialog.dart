import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../orders/domain/order.dart';
import '../../orders/presentation/receipt_printer_provider.dart';
import '../domain/payment_plan.dart';
import 'cart_controller.dart';

/// Takes the payment(s) for the current cart and submits the checkout.
/// Pops the completed [Order]. On failure the cart and its sale key stay, so
/// "Confirm" again is a safe retry (the server never charges twice).
class PaymentDialog extends ConsumerStatefulWidget {
  const PaymentDialog({super.key});

  @override
  ConsumerState<PaymentDialog> createState() => _PaymentDialogState();
}

class _Row {
  _Row(this.method, int amount)
    : amount = TextEditingController(text: amount > 0 ? '$amount' : ''),
      reference = TextEditingController();

  PaymentMethod method;
  final TextEditingController amount;
  final TextEditingController reference;

  PaymentInput toInput() => PaymentInput(
    method: method,
    amount: int.tryParse(amount.text) ?? 0,
    reference: method == PaymentMethod.cash ? null : reference.text,
  );

  void dispose() {
    amount.dispose();
    reference.dispose();
  }
}

class _PaymentDialogState extends ConsumerState<PaymentDialog> {
  final List<_Row> _rows = [];
  bool _busy = false;
  String? _error;
  bool _pricesStale = false;

  int get _total => ref.read(cartControllerProvider).pricing.total;

  @override
  void initState() {
    super.initState();
    if (_total > 0) _rows.add(_Row(PaymentMethod.cash, _total));
  }

  @override
  void dispose() {
    for (final r in _rows) {
      r.dispose();
    }
    super.dispose();
  }

  List<PaymentInput> get _inputs => [for (final r in _rows) r.toInput()];

  Future<void> _confirm() async {
    setState(() {
      _busy = true;
      _error = null;
      _pricesStale = false;
    });
    try {
      final order = await ref
          .read(posRepositoryProvider)
          .checkout(ref.read(cartControllerProvider), _inputs);
      if (mounted) Navigator.of(context).pop<Order>(order);
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _error = _describe(e);
          _pricesStale = e.errors['pricing'] is Map<String, dynamic>;
        });
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _refreshPrices() async {
    setState(() => _busy = true);
    try {
      await ref.read(cartControllerProvider.notifier).refreshPrices();
      if (mounted) {
        setState(() {
          _pricesStale = false;
          _error = 'Prices updated. Check the total and confirm again.';
        });
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  String _describe(ApiException e) {
    final stock = e.errors['stock'];
    if (stock is List && stock.isNotEmpty) {
      final lines = stock.whereType<Map<String, dynamic>>().map(
        (s) => '${s['sku']}: only ${s['available']} left',
      );
      return 'Not enough stock. ${lines.join(', ')}.';
    }
    final pricing = e.errors['pricing'];
    if (pricing is Map<String, dynamic>) {
      return 'Prices changed: the total is now '
          '${formatVnd(pricing['total'] as int)}. '
          'Update the prices to continue.';
    }
    if (e.statusCode == null) {
      return '${e.message} Confirm again to retry — '
          'the sale will not be charged twice.';
    }
    final first = e.errors.values
        .whereType<List<dynamic>>()
        .expand((v) => v)
        .firstOrNull;
    return first?.toString() ?? e.message;
  }

  @override
  Widget build(BuildContext context) {
    final total = ref.watch(cartControllerProvider).pricing.total;
    final plan = PaymentPlan.of(total, _inputs);
    final hasCash = _rows.any((r) => r.method == PaymentMethod.cash);
    final nonCash = _inputs
        .where((p) => p.method != PaymentMethod.cash)
        .fold(0, (a, p) => a + p.amount);

    return AlertDialog(
      title: Text('Charge ${formatVnd(total)}'),
      content: SizedBox(
        width: 420,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (total == 0) const Text('Nothing to pay.'),
              for (var i = 0; i < _rows.length; i++) ..._rowFields(i, nonCash),
              if (total > 0 && _rows.length < 5)
                Align(
                  alignment: Alignment.centerLeft,
                  child: TextButton.icon(
                    key: const Key('payment-add'),
                    icon: const Icon(Icons.add),
                    label: const Text('Split payment'),
                    onPressed: _busy
                        ? null
                        : () => setState(
                            () => _rows.add(
                              _Row(
                                hasCash
                                    ? PaymentMethod.card
                                    : PaymentMethod.cash,
                                plan.remaining,
                              ),
                            ),
                          ),
                  ),
                ),
              const Divider(),
              _line('Paid', formatVnd(plan.paid)),
              if (plan.remaining > 0)
                _line(
                  'Remaining',
                  formatVnd(plan.remaining),
                  key: const Key('payment-remaining'),
                ),
              if (plan.change > 0)
                _line(
                  'Change',
                  formatVnd(plan.change),
                  key: const Key('payment-change'),
                  bold: true,
                ),
              if (!plan.isValid && plan.error != null && _rows.isNotEmpty)
                Text(
                  plan.error!,
                  style: TextStyle(color: Colors.orange.shade900),
                ),
              if (_error != null)
                Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: Text(
                    _error!,
                    key: const Key('payment-error'),
                    style: TextStyle(
                      color: Theme.of(context).colorScheme.error,
                    ),
                  ),
                ),
              if (_pricesStale)
                Align(
                  alignment: Alignment.centerLeft,
                  child: TextButton(
                    key: const Key('payment-refresh-prices'),
                    onPressed: _busy ? null : _refreshPrices,
                    child: const Text('Update prices'),
                  ),
                ),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: _busy ? null : () => Navigator.of(context).pop(),
          child: const Text('Back'),
        ),
        FilledButton(
          key: const Key('payment-confirm'),
          onPressed: _busy || !plan.isValid ? null : _confirm,
          child: _busy
              ? const SizedBox.square(
                  dimension: 18,
                  child: CircularProgressIndicator(strokeWidth: 2),
                )
              : const Text('Confirm payment'),
        ),
      ],
    );
  }

  List<Widget> _rowFields(int i, int nonCash) {
    final row = _rows[i];
    final total = ref.read(cartControllerProvider).pricing.total;
    return [
      Row(
        children: [
          DropdownButton<PaymentMethod>(
            key: Key('payment-method-$i'),
            value: row.method,
            items: [
              for (final m in PaymentMethod.values)
                DropdownMenuItem(value: m, child: Text(m.label)),
            ],
            onChanged: _busy
                ? null
                : (m) => setState(() => row.method = m ?? row.method),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: TextField(
              key: Key('payment-amount-$i'),
              controller: row.amount,
              enabled: !_busy,
              keyboardType: TextInputType.number,
              inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              decoration: InputDecoration(
                labelText: row.method == PaymentMethod.cash
                    ? 'Cash received'
                    : 'Amount',
                suffixText: '₫',
              ),
              onChanged: (_) => setState(() {}),
            ),
          ),
          if (_rows.length > 1)
            IconButton(
              tooltip: 'Remove payment',
              icon: const Icon(Icons.close),
              onPressed: _busy ? null : () => _remove(i),
            ),
        ],
      ),
      if (row.method == PaymentMethod.cash)
        Wrap(
          spacing: 6,
          children: [
            for (final amount in cashSuggestions(total - nonCash))
              ActionChip(
                key: Key('cash-$amount'),
                label: Text(formatVnd(amount)),
                onPressed: _busy
                    ? null
                    : () => setState(() => row.amount.text = '$amount'),
              ),
          ],
        )
      else
        TextField(
          key: Key('payment-reference-$i'),
          controller: row.reference,
          enabled: !_busy,
          decoration: const InputDecoration(
            labelText: 'Reference (optional)',
            isDense: true,
          ),
        ),
      const SizedBox(height: 8),
    ];
  }

  void _remove(int i) {
    final row = _rows.removeAt(i);
    setState(() {});
    // Dispose after the rebuild that removes its text fields.
    WidgetsBinding.instance.addPostFrameCallback((_) => row.dispose());
  }

  Widget _line(String label, String value, {Key? key, bool bold = false}) {
    final style = bold ? Theme.of(context).textTheme.titleMedium : null;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 2),
      child: Row(
        children: [
          Expanded(child: Text(label, style: style)),
          Text(value, key: key, style: style),
        ],
      ),
    );
  }
}

/// Shown after a successful checkout.
class ReceiptDialog extends ConsumerWidget {
  const ReceiptDialog({super.key, required this.order});
  final Order order;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    return AlertDialog(
      icon: const Icon(Icons.check_circle, color: Colors.green, size: 40),
      title: Text('Paid · ${order.code}'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            formatVnd(order.total),
            style: Theme.of(context).textTheme.headlineSmall,
          ),
          for (final p in order.payments)
            Text('${p.method.label}: ${formatVnd(p.tendered)}'),
          if (order.changeDue > 0)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Text(
                'Change: ${formatVnd(order.changeDue)}',
                key: const Key('receipt-change'),
                style: Theme.of(context).textTheme.titleLarge,
              ),
            ),
        ],
      ),
      actions: [
        TextButton.icon(
          key: const Key('receipt-print'),
          icon: const Icon(Icons.print_outlined),
          label: const Text('Print'),
          onPressed: () async {
            final messenger = ScaffoldMessenger.of(context);
            try {
              await ref.read(receiptPrinterProvider).print(order);
            } on Object {
              messenger.showSnackBar(
                const SnackBar(content: Text('Could not print the receipt')),
              );
            }
          },
        ),
        FilledButton(
          key: const Key('receipt-new-sale'),
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('New sale'),
        ),
      ],
    );
  }
}
