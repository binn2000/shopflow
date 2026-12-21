import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../domain/cash_shift.dart';
import 'cash_controller.dart';
import '../../../core/l10n/locale_controller.dart';

String _firstError(ApiException e) =>
    e.errors.values
        .whereType<List<dynamic>>()
        .expand((v) => v)
        .firstOrNull
        ?.toString() ??
    e.message;

/// Opening the drawer: the counted float.
class OpenShiftDialog extends ConsumerStatefulWidget {
  const OpenShiftDialog({super.key, required this.storeId});
  final int storeId;

  @override
  ConsumerState<OpenShiftDialog> createState() => _OpenShiftDialogState();
}

class _OpenShiftDialogState extends ConsumerState<OpenShiftDialog> {
  final _float = TextEditingController(text: '0');
  final _note = TextEditingController();
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _float.dispose();
    _note.dispose();
    super.dispose();
  }

  Future<void> _open() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref
          .read(cashActionsProvider)
          .open(widget.storeId, int.parse(_float.text), note: _note.text);
      if (mounted) Navigator.of(context).pop(true);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = _firstError(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: Text(context.l10n.cashOpenDialogTitle),
    content: Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        TextField(
          key: const Key('open-float'),
          controller: _float,
          keyboardType: TextInputType.number,
          inputFormatters: [FilteringTextInputFormatter.digitsOnly],
          decoration: InputDecoration(
            labelText: context.l10n.cashFloatLabel,
            suffixText: '₫',
          ),
          onChanged: (_) => setState(() {}),
        ),
        TextField(
          key: const Key('open-note'),
          controller: _note,
          maxLength: 255,
          decoration: InputDecoration(labelText: context.l10n.cashNoteOptional),
        ),
        if (_error != null)
          Text(
            _error!,
            key: const Key('open-error'),
            style: TextStyle(color: Theme.of(context).colorScheme.error),
          ),
      ],
    ),
    actions: [
      TextButton(
        onPressed: _busy ? null : () => Navigator.of(context).pop(false),
        child: Text(context.l10n.commonCancel),
      ),
      FilledButton(
        key: const Key('open-confirm'),
        onPressed: _busy || int.tryParse(_float.text) == null ? null : _open,
        child: Text(context.l10n.cashOpenSubmit),
      ),
    ],
  );
}

/// Cash put into or taken out of the drawer, with the reason.
class MovementDialog extends ConsumerStatefulWidget {
  const MovementDialog({
    super.key,
    required this.storeId,
    required this.shiftId,
    required this.expectedCash,
  });
  final int storeId;
  final int shiftId;
  final int expectedCash;

  @override
  ConsumerState<MovementDialog> createState() => _MovementDialogState();
}

class _MovementDialogState extends ConsumerState<MovementDialog> {
  CashMovementType _type = CashMovementType.payOut;
  final _amount = TextEditingController();
  final _reason = TextEditingController();
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _amount.dispose();
    _reason.dispose();
    super.dispose();
  }

  int get _value => int.tryParse(_amount.text) ?? 0;

  bool get _valid => _value > 0 && _reason.text.trim().isNotEmpty;

  Future<void> _save() async {
    if (_type == CashMovementType.payOut && _value > widget.expectedCash) {
      setState(
        () => _error = context.l10n.cashMovementTooMuch(
          formatVnd(widget.expectedCash),
        ),
      );
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref
          .read(cashActionsProvider)
          .movement(
            widget.storeId,
            widget.shiftId,
            type: _type,
            amount: _value,
            reason: _reason.text.trim(),
          );
      if (mounted) Navigator.of(context).pop(true);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = _firstError(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: Text(context.l10n.cashMovementTitle),
    content: Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        SegmentedButton<CashMovementType>(
          key: const Key('movement-type'),
          segments: [
            for (final t in CashMovementType.values)
              ButtonSegment(value: t, label: Text(t.localized(context.l10n))),
          ],
          selected: {_type},
          onSelectionChanged: (s) => setState(() => _type = s.first),
        ),
        TextField(
          key: const Key('movement-amount'),
          controller: _amount,
          keyboardType: TextInputType.number,
          inputFormatters: [FilteringTextInputFormatter.digitsOnly],
          decoration: InputDecoration(
            labelText: context.l10n.commonAmount,
            suffixText: '₫',
          ),
          onChanged: (_) => setState(() {}),
        ),
        TextField(
          key: const Key('movement-reason'),
          controller: _reason,
          maxLength: 255,
          decoration: InputDecoration(
            labelText: context.l10n.commonReason,
            helperText: context.l10n.cashMovementReasonHint,
          ),
          onChanged: (_) => setState(() {}),
        ),
        if (_error != null)
          Text(
            _error!,
            key: const Key('movement-error'),
            style: TextStyle(color: Theme.of(context).colorScheme.error),
          ),
      ],
    ),
    actions: [
      TextButton(
        onPressed: _busy ? null : () => Navigator.of(context).pop(false),
        child: Text(context.l10n.commonCancel),
      ),
      FilledButton(
        key: const Key('movement-save'),
        onPressed: _busy || !_valid ? null : _save,
        child: Text(context.l10n.commonSave),
      ),
    ],
  );
}

/// Closing: the cash that was counted. The difference to what is expected is shown as the cashier types and a
/// note is required when there is one; the server works it out again with the figures of that moment.
class CloseShiftDialog extends ConsumerStatefulWidget {
  const CloseShiftDialog({super.key, required this.shift});
  final CashShift shift;

  @override
  ConsumerState<CloseShiftDialog> createState() => _CloseShiftDialogState();
}

class _CloseShiftDialogState extends ConsumerState<CloseShiftDialog> {
  final _counted = TextEditingController();
  final _note = TextEditingController();
  bool _busy = false;
  String? _error;

  int get _expected => widget.shift.summary?.expectedCash ?? 0;
  int? get _value => int.tryParse(_counted.text);
  int? get _difference => _value == null ? null : _value! - _expected;

  @override
  void dispose() {
    _counted.dispose();
    _note.dispose();
    super.dispose();
  }

  bool get _valid =>
      _value != null && (_difference == 0 || _note.text.trim().isNotEmpty);

  Future<void> _close() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref
          .read(cashActionsProvider)
          .close(
            widget.shift.storeId,
            widget.shift.id,
            countedCash: _value!,
            note: _note.text,
          );
      if (mounted) Navigator.of(context).pop(true);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = _firstError(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final diff = _difference;
    return AlertDialog(
      title: Text(context.l10n.cashCloseDialogTitle),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            context.l10n.cashExpectedInDrawerValue(formatVnd(_expected)),
            key: const Key('close-expected'),
          ),
          TextField(
            key: const Key('close-counted'),
            controller: _counted,
            keyboardType: TextInputType.number,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            decoration: InputDecoration(
              labelText: context.l10n.cashCountedCash,
              suffixText: '₫',
            ),
            onChanged: (_) => setState(() {}),
          ),
          if (diff != null && diff != 0)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Text(
                diff < 0
                    ? context.l10n.cashShortBy(formatVnd(-diff))
                    : context.l10n.cashOverBy(formatVnd(diff)),
                key: const Key('close-difference'),
                style: TextStyle(
                  color: diff < 0
                      ? Colors.red.shade700
                      : Colors.orange.shade800,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
          if (diff != null && diff != 0)
            TextField(
              key: const Key('close-note'),
              controller: _note,
              maxLength: 500,
              decoration: InputDecoration(
                labelText: context.l10n.cashWhyDifferent,
              ),
              onChanged: (_) => setState(() {}),
            ),
          if (_error != null)
            Text(
              _error!,
              key: const Key('close-error'),
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
        ],
      ),
      actions: [
        TextButton(
          onPressed: _busy ? null : () => Navigator.of(context).pop(false),
          child: Text(context.l10n.commonCancel),
        ),
        FilledButton(
          key: const Key('close-confirm'),
          onPressed: _busy || !_valid ? null : _close,
          child: Text(context.l10n.cashCloseSubmit),
        ),
      ],
    );
  }
}
