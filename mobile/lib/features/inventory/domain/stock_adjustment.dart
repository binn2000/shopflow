import '../../../l10n/app_localizations.dart';

/// Reasons accepted by `POST /stores/{id}/stock-adjustments`.
enum AdjustmentReason {
  opening('opening', 'Opening stock'),
  count('count', 'Stock count'),
  damage('damage', 'Damaged'),
  loss('loss', 'Lost / stolen'),
  found('found', 'Found'),
  other('other', 'Other');

  const AdjustmentReason(this.value, this.label);
  final String value;
  final String label;

  String localized(AppLocalizations l) => switch (this) {
    opening => l.reasonOpening,
    count => l.reasonCount,
    damage => l.reasonDamage,
    loss => l.reasonLoss,
    found => l.reasonFound,
    other => l.reasonOther,
  };
}

/// One line: exactly one of [quantityChange] (±, not 0) or [countedQuantity] (≥ 0).
class AdjustmentLine {
  const AdjustmentLine.change(this.variantId, int change)
    : quantityChange = change,
      countedQuantity = null;
  const AdjustmentLine.count(this.variantId, int counted)
    : countedQuantity = counted,
      quantityChange = null;

  final int variantId;
  final int? quantityChange;
  final int? countedQuantity;

  Map<String, dynamic> toJson() => {
    'product_variant_id': variantId,
    'quantity_change': ?quantityChange,
    'counted_quantity': ?countedQuantity,
  };
}

class AdjustmentInput {
  const AdjustmentInput({required this.reason, required this.lines, this.note});
  final AdjustmentReason reason;
  final List<AdjustmentLine> lines;
  final String? note;

  Map<String, dynamic> toJson() => {
    'reason': reason.value,
    if (note != null && note!.trim().isNotEmpty) 'note': note!.trim(),
    'items': [for (final l in lines) l.toJson()],
  };
}

/// Created adjustment (only what the app needs to show).
class StockAdjustmentResult {
  const StockAdjustmentResult({required this.id, required this.code});
  final int id;
  final String code;

  factory StockAdjustmentResult.fromJson(Map<String, dynamic> json) =>
      StockAdjustmentResult(
        id: json['id'] as int,
        code: json['code'] as String,
      );
}
