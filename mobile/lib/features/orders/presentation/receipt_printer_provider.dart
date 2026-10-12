import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../data/receipt_pdf.dart';

/// The printer used by the Print buttons; tests override it so no print dialog opens.
final receiptPrinterProvider = Provider<ReceiptPrinter>(
  (ref) => const PdfReceiptPrinter(),
);
