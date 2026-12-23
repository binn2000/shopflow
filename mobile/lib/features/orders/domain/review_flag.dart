import '../../../l10n/app_localizations.dart';

/// Why the server flagged an offline sale; an unknown flag is shown as sent.
String reviewFlagLabel(AppLocalizations l, String flag) => switch (flag) {
  'negative_stock' => l.flagNegativeStock,
  'held_stock_taken' => l.flagHeldStockTaken,
  'price_changed' => l.flagPriceChanged,
  'item_unavailable' => l.flagItemUnavailable,
  'customer_unavailable' => l.flagCustomerUnavailable,
  'customer_matched' => l.flagCustomerMatched,
  'clock_ahead' => l.flagClockAhead,
  'clock_skew_minor' => l.flagClockSkewMinor,
  'clock_skew_major' => l.flagClockSkewMajor,
  _ => flag,
};
