import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/locale_controller.dart';
import '../../../l10n/app_localizations.dart';
import '../data/receipt_pdf.dart';

/// The printer used by the Print buttons; tests override it so no print dialog opens.
/// The receipt is printed in the language the user has chosen in the app.
final receiptPrinterProvider = Provider<ReceiptPrinter>(
  (ref) => PdfReceiptPrinter(
    () => lookupAppLocalizations(
      Locale(effectiveLanguageCode(ref.read(localeProvider))),
    ),
  ),
);
