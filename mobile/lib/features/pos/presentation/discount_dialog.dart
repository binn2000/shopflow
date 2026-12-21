import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../core/utils/money.dart';
import '../domain/pricing.dart';
import '../../../core/l10n/locale_controller.dart';

/// Edit a discount on [base] (line gross or order subtotal). Pops the new
/// discount, or `null` inside a [DiscountResult] to remove it.
class DiscountResult {
  const DiscountResult(this.discount);
  final Discount? discount;
}

class DiscountDialog extends StatefulWidget {
  const DiscountDialog({
    super.key,
    required this.title,
    required this.base,
    required this.maxPercent,
    required this.canOverride,
    this.current,
  });

  final String title;
  final int base;
  final int maxPercent;
  final bool canOverride;
  final Discount? current;

  @override
  State<DiscountDialog> createState() => _DiscountDialogState();
}

class _DiscountDialogState extends State<DiscountDialog> {
  late DiscountType _type = widget.current?.type ?? DiscountType.percent;
  late final _value = TextEditingController(
    text: widget.current?.value.toString() ?? '',
  );

  @override
  void dispose() {
    _value.dispose();
    super.dispose();
  }

  Discount? get _discount {
    final v = int.tryParse(_value.text);
    if (v == null || v <= 0) return null;
    return _type == DiscountType.percent
        ? Discount.percent(v.clamp(1, 100))
        : Discount.amount(v);
  }

  @override
  Widget build(BuildContext context) {
    final d = _discount;
    final amount = d?.amountOf(widget.base) ?? 0;
    final over = discountExceedsLimit(amount, widget.base, widget.maxPercent);
    return AlertDialog(
      title: Text(widget.title),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(context.l10n.discountOn(formatVnd(widget.base))),
          const SizedBox(height: 12),
          SegmentedButton<DiscountType>(
            segments: const [
              ButtonSegment(value: DiscountType.percent, label: Text('%')),
              ButtonSegment(value: DiscountType.amount, label: Text('VND')),
            ],
            selected: {_type},
            onSelectionChanged: (s) => setState(() => _type = s.first),
          ),
          TextField(
            key: const Key('discount-value'),
            controller: _value,
            autofocus: true,
            keyboardType: TextInputType.number,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            decoration: InputDecoration(
              labelText: _type == DiscountType.percent
                  ? context.l10n.discountPercent
                  : context.l10n.commonAmount,
              suffixText: _type == DiscountType.percent ? '%' : '₫',
              helperText: d == null ? null : '− ${formatVnd(amount)}',
            ),
            onChanged: (_) => setState(() {}),
          ),
          if (over && !widget.canOverride)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Text(
                context.l10n.discountOverLimit(widget.maxPercent),
                key: const Key('discount-over-limit'),
                style: TextStyle(color: Colors.orange.shade900),
              ),
            ),
        ],
      ),
      actions: [
        if (widget.current != null)
          TextButton(
            onPressed: () =>
                Navigator.of(context).pop(const DiscountResult(null)),
            child: Text(context.l10n.commonRemove),
          ),
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: Text(context.l10n.commonCancel),
        ),
        FilledButton(
          onPressed: d == null
              ? null
              : () => Navigator.of(context).pop(DiscountResult(d)),
          child: Text(context.l10n.commonApply),
        ),
      ],
    );
  }
}
