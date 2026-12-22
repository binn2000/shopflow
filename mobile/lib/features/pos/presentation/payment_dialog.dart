import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../offline/domain/pending_sale.dart';
import '../../offline/presentation/offline_controller.dart';
import '../../orders/domain/order.dart';
import '../../orders/presentation/receipt_printer_provider.dart';
import '../domain/payment_plan.dart';
import '../domain/cart.dart';
import 'cart_controller.dart';
import '../../../core/l10n/locale_controller.dart';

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
          .read(offlineControllerProvider.notifier)
          .checkout(ref.read(cartControllerProvider), _inputs);
      if (mounted) Navigator.of(context).pop<Order>(order);
    } on OfflineSaleRefused catch (e) {
      if (mounted) setState(() => _error = _refusal(e));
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
          _error = context.l10n.paymentPricesUpdated;
        });
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  String _refusal(OfflineSaleRefused e) {
    final l10n = context.l10n;
    final config = ref.read(posConfigProvider).valueOrNull ?? const PosConfig();
    return switch (e.reason) {
      OfflineRefusal.needsApproval => l10n.offlineRefusedApproval,
      OfflineRefusal.notSignedIn => l10n.offlineRefusedNotSignedIn,
      OfflineRefusal.limitReached =>
        e.limit == OfflineLimit.tooOld
            ? l10n.offlineRefusedTooOld(config.offlineMaxHours)
            : l10n.offlineRefusedTooMany(config.offlineMaxOrders),
    };
  }

  String _describe(ApiException e) {
    final l10n = context.l10n;
    final stock = e.errors['stock'];
    if (stock is List && stock.isNotEmpty) {
      final lines = stock.whereType<Map<String, dynamic>>().map(
        (s) => l10n.paymentStockLine('${s['sku']}', '${s['available']}'),
      );
      return l10n.paymentNotEnoughStock(lines.join(', '));
    }
    final pricing = e.errors['pricing'];
    if (pricing is Map<String, dynamic>) {
      return l10n.paymentPricesChanged(formatVnd(pricing['total'] as int));
    }
    if (e.statusCode == null) {
      return l10n.paymentRetrySafe(e.message);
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
      title: Text(context.l10n.posChargeAmount(formatVnd(total))),
      content: SizedBox(
        width: 420,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (total == 0) Text(context.l10n.paymentNothingToPay),
              for (var i = 0; i < _rows.length; i++) ..._rowFields(i, nonCash),
              if (total > 0 && _rows.length < 5)
                Align(
                  alignment: Alignment.centerLeft,
                  child: TextButton.icon(
                    key: const Key('payment-add'),
                    icon: const Icon(Icons.add),
                    label: Text(context.l10n.paymentSplit),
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
              _line(context.l10n.paymentPaid, formatVnd(plan.paid)),
              if (plan.remaining > 0)
                _line(
                  context.l10n.paymentRemaining,
                  formatVnd(plan.remaining),
                  key: const Key('payment-remaining'),
                ),
              if (plan.change > 0)
                _line(
                  context.l10n.paymentChange,
                  formatVnd(plan.change),
                  key: const Key('payment-change'),
                  bold: true,
                ),
              if (!plan.isValid && plan.error != null && _rows.isNotEmpty)
                Text(
                  plan.issue!.message(context.l10n),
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
                    child: Text(context.l10n.paymentUpdatePrices),
                  ),
                ),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: _busy ? null : () => Navigator.of(context).pop(),
          child: Text(context.l10n.commonBack),
        ),
        FilledButton(
          key: const Key('payment-confirm'),
          onPressed: _busy || !plan.isValid ? null : _confirm,
          child: _busy
              ? const SizedBox.square(
                  dimension: 18,
                  child: CircularProgressIndicator(strokeWidth: 2),
                )
              : Text(context.l10n.paymentConfirm),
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
                DropdownMenuItem(
                  value: m,
                  child: Text(m.localized(context.l10n)),
                ),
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
                    ? context.l10n.paymentCashReceived
                    : context.l10n.commonAmount,
                suffixText: '₫',
              ),
              onChanged: (_) => setState(() {}),
            ),
          ),
          if (_rows.length > 1)
            IconButton(
              tooltip: context.l10n.paymentRemovePayment,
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
          decoration: InputDecoration(
            labelText: context.l10n.paymentReference,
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
      title: Text(context.l10n.receiptPaid(order.code)),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (order.id == 0)
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Text(
                context.l10n.offlineReceiptNote,
                key: const Key('receipt-offline-note'),
                textAlign: TextAlign.center,
              ),
            ),
          Text(
            formatVnd(order.total),
            style: Theme.of(context).textTheme.headlineSmall,
          ),
          for (final p in order.payments)
            Text(
              '${p.method.localized(context.l10n)}: ${formatVnd(p.tendered)}',
            ),
          if (order.changeDue > 0)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Text(
                context.l10n.receiptChange(formatVnd(order.changeDue)),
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
          label: Text(context.l10n.receiptPrint),
          onPressed: () async {
            final messenger = ScaffoldMessenger.of(context);
            final failed = context.l10n.receiptPrintFailed;
            try {
              await ref.read(receiptPrinterProvider).print(order);
            } on Object {
              messenger.showSnackBar(SnackBar(content: Text(failed)));
            }
          },
        ),
        FilledButton(
          key: const Key('receipt-new-sale'),
          onPressed: () => Navigator.of(context).pop(),
          child: Text(context.l10n.receiptNewSale),
        ),
      ],
    );
  }
}
