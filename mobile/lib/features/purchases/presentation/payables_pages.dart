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
import '../../../core/l10n/locale_controller.dart';

/// What the company owes each supplier (`payables.view`). Tap a supplier for the account and to pay.
class PayablesPage extends ConsumerWidget {
  const PayablesPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final overview = ref.watch(payablesOverviewProvider);
    return Scaffold(
      appBar: AppBar(title: Text(context.l10n.supplierPayablesTooltip)),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(payablesOverviewProvider.future),
        child: overview.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (e, _) => StateMessage(
            icon: Icons.error_outline,
            text: e is ApiException
                ? e.message
                : context.l10n.commonSomethingWentWrong,
            actionLabel: context.l10n.commonRetry,
            onAction: () => ref.invalidate(payablesOverviewProvider),
          ),
          data: (o) => o.suppliers.isEmpty
              ? StateMessage(
                  icon: Icons.account_balance_wallet_outlined,
                  text: context.l10n.payablesEmpty,
                )
              : ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  children: [
                    ListTile(
                      title: Text(context.l10n.payablesTotalOwed),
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
                          s.returned > 0
                              ? context.l10n.payablesSummaryReturned(
                                  formatVnd(s.received),
                                  formatVnd(s.paid),
                                  formatVnd(s.returned),
                                )
                              : context.l10n.payablesSummary(
                                  formatVnd(s.received),
                                  formatVnd(s.paid),
                                ),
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
      appBar: AppBar(
        title: Text(account.valueOrNull?.name ?? context.l10n.poSupplier),
      ),
      body: account.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => StateMessage(
          icon: Icons.error_outline,
          text: e is ApiException
              ? e.message
              : context.l10n.commonSomethingWentWrong,
          actionLabel: context.l10n.commonRetry,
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
                    _row(context, context.l10n.ledgerGoodsReceived, a.received),
                    _row(
                      context,
                      context.l10n.ledgerGoodsReturned,
                      -a.returned,
                    ),
                    _row(context, context.l10n.accountPaid, -a.paid),
                    const Divider(),
                    _row(
                      context,
                      context.l10n.accountOwed,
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
                  label: Text(context.l10n.accountRecordPayment),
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
            Text(
              context.l10n.accountLedger,
              style: Theme.of(context).textTheme.titleSmall,
            ),
            if (a.ledger.isEmpty) Text(context.l10n.accountNothingYet),
            for (final e in a.ledger)
              ListTile(
                key: ValueKey('ledger-${e.type.value}-${e.id}'),
                contentPadding: EdgeInsets.zero,
                dense: true,
                title: Text(
                  '${e.type.localized(context.l10n)} · ${e.code}',
                  style: e.voided
                      ? const TextStyle(decoration: TextDecoration.lineThrough)
                      : null,
                ),
                subtitle: Text(
                  [
                    formatDateTime(e.date),
                    ?e.purchaseOrderCode,
                    if (e.voided)
                      context.l10n.accountVoided(e.voidReason ?? '')
                    else if (e.note != null && e.note!.isNotEmpty)
                      e.note!,
                  ].join(' · '),
                ),
                trailing: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      e.amount < 0
                          ? '− ${formatVnd(-e.amount)}'
                          : formatVnd(e.amount),
                      style: e.voided
                          ? const TextStyle(
                              decoration: TextDecoration.lineThrough,
                            )
                          : null,
                    ),
                    if (canPay && e.isPayment && !e.voided)
                      PopupMenuButton<String>(
                        key: ValueKey('payment-menu-${e.id}'),
                        onSelected: (v) => v == 'edit'
                            ? _edit(context, a, e)
                            : _void(context, ref, a, e),
                        itemBuilder: (_) => [
                          PopupMenuItem(
                            value: 'edit',
                            child: Text(context.l10n.commonEdit),
                          ),
                          PopupMenuItem(
                            value: 'void',
                            child: Text(context.l10n.accountVoid),
                          ),
                        ],
                      ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }

  Future<void> _edit(BuildContext context, SupplierAccount a, LedgerEntry e) =>
      showDialog<bool>(
        context: context,
        builder: (_) => PayDialog(
          supplierId: supplierId,
          supplierName: a.name,
          owed:
              a.balance -
              e.amount, // e.amount is negative: its own amount is free again
          editing: e,
        ),
      );

  Future<void> _void(
    BuildContext context,
    WidgetRef ref,
    SupplierAccount a,
    LedgerEntry e,
  ) async {
    final messenger = ScaffoldMessenger.of(context);
    final l10n = context.l10n;
    final reason = await showDialog<String>(
      context: context,
      builder: (_) => _VoidReasonDialog(code: e.code),
    );
    if (reason == null) return;
    try {
      await voidSupplierPayment(ref, supplierId, e.id, reason);
      messenger.showSnackBar(SnackBar(content: Text(l10n.voidDone(e.code))));
    } on ApiException catch (err) {
      messenger.showSnackBar(SnackBar(content: Text(err.message)));
    }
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
    this.editing,
  });

  final int supplierId;
  final String supplierName;

  /// The most that may be entered: what is owed, plus this payment's own amount when it is being corrected.
  final int owed;

  /// The payment being corrected (null = a new payment).
  final LedgerEntry? editing;

  @override
  ConsumerState<PayDialog> createState() => _PayDialogState();
}

class _PayDialogState extends ConsumerState<PayDialog> {
  late final _amount = TextEditingController(
    text: '${widget.editing == null ? widget.owed : -widget.editing!.amount}',
  );
  late final _reference = TextEditingController(
    text: widget.editing?.reference ?? '',
  );
  late final _note = TextEditingController(text: widget.editing?.note ?? '');
  late String _method = widget.editing?.method ?? 'bank_transfer';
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
        () => _error = context.l10n.payEnterAmount(formatVnd(widget.owed)),
      );
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final input = SupplierPaymentInput(
        amount: _value,
        method: _method,
        reference: _reference.text,
        note: _note.text,
      );
      final editing = widget.editing;
      if (editing == null) {
        await paySupplier(ref, widget.supplierId, input);
      } else {
        await updateSupplierPayment(ref, widget.supplierId, editing.id, input);
      }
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
      title: Text(
        widget.editing == null
            ? context.l10n.payTitle(widget.supplierName)
            : context.l10n.payEditTitle(widget.editing!.code),
      ),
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
                labelText: context.l10n.commonAmount,
                suffixText: '₫',
                helperText: context.l10n.payOwed(formatVnd(widget.owed)),
              ),
            ),
            DropdownButtonFormField<String>(
              key: const Key('pay-method'),
              initialValue: _method,
              decoration: InputDecoration(labelText: context.l10n.payPaidBy),
              items: [
                DropdownMenuItem(
                  value: 'bank_transfer',
                  child: Text(context.l10n.methodBankTransfer),
                ),
                DropdownMenuItem(
                  value: 'cash',
                  child: Text(context.l10n.methodCash),
                ),
              ],
              onChanged: (v) => setState(() => _method = v ?? _method),
            ),
            TextField(
              key: const Key('pay-reference'),
              controller: _reference,
              maxLength: 100,
              decoration: InputDecoration(
                labelText: context.l10n.paymentReference,
              ),
            ),
            TextField(
              key: const Key('pay-note'),
              controller: _note,
              maxLength: 500,
              decoration: InputDecoration(labelText: context.l10n.commonNote),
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
          child: Text(context.l10n.commonCancel),
        ),
        FilledButton(
          key: const Key('pay-confirm'),
          onPressed: _busy ? null : _submit,
          child: Text(
            widget.editing == null
                ? context.l10n.payConfirm
                : context.l10n.commonSave,
          ),
        ),
      ],
    );
  }
}

class _VoidReasonDialog extends StatefulWidget {
  const _VoidReasonDialog({required this.code});
  final String code;

  @override
  State<_VoidReasonDialog> createState() => _VoidReasonDialogState();
}

class _VoidReasonDialogState extends State<_VoidReasonDialog> {
  final _reason = TextEditingController();

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: Text(context.l10n.voidTitle(widget.code)),
    content: Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(context.l10n.voidExplain),
        TextField(
          key: const Key('void-reason'),
          controller: _reason,
          maxLength: 500,
          decoration: InputDecoration(labelText: context.l10n.commonReason),
          onChanged: (_) => setState(() {}),
        ),
      ],
    ),
    actions: [
      TextButton(
        onPressed: () => Navigator.pop(context),
        child: Text(context.l10n.commonBack),
      ),
      FilledButton(
        key: const Key('void-confirm'),
        onPressed: _reason.text.trim().isEmpty
            ? null
            : () => Navigator.pop(context, _reason.text.trim()),
        child: Text(context.l10n.accountVoid),
      ),
    ],
  );
}
