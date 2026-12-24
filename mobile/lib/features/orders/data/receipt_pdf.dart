import 'dart:typed_data';

import 'package:flutter/services.dart' show rootBundle;
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;
import 'package:printing/printing.dart';

import '../../../core/utils/money.dart';
import '../../../l10n/app_localizations.dart';
import '../../../l10n/app_localizations_en.dart';
import '../domain/order.dart';

/// Prints (or saves/shares, depending on the platform's print dialog) the receipt of an order.
/// Behind an interface so tests never open a print dialog.
abstract class ReceiptPrinter {
  Future<void> print(Order order);
}

class PdfReceiptPrinter implements ReceiptPrinter {
  /// [l10n] gives the receipt's language at print time (the app's active language).
  const PdfReceiptPrinter([this.l10n]);

  final AppLocalizations Function()? l10n;

  @override
  Future<void> print(Order order) async {
    final bytes = await buildReceiptPdf(order, l10n: l10n?.call());
    await Printing.layoutPdf(
      name: order.code,
      format: PdfPageFormat.roll80,
      onLayout: (_) async => bytes,
    );
  }
}

String _dateTime(DateTime d) {
  String two(int v) => v.toString().padLeft(2, '0');
  return '${two(d.day)}/${two(d.month)}/${d.year} ${two(d.hour)}:${two(d.minute)}';
}

/// An 80 mm thermal-style receipt. The numbers are the server's snapshot on the order (nothing is
/// recomputed except the line amount before discounts, unit price × quantity).
///
/// Uses Roboto from the app's assets: the built-in PDF fonts cannot draw Vietnamese letters or ₫.
Future<Uint8List> buildReceiptPdf(
  Order order, {
  pw.Font? regular,
  pw.Font? bold,
  AppLocalizations? l10n,
}) async {
  final t = l10n ?? AppLocalizationsEn();
  final base =
      regular ??
      pw.Font.ttf(await rootBundle.load('assets/fonts/Roboto-Regular.ttf'));
  final strong =
      bold ??
      pw.Font.ttf(await rootBundle.load('assets/fonts/Roboto-Bold.ttf'));
  final doc = pw.Document(
    theme: pw.ThemeData.withFont(base: base, bold: strong),
  );

  pw.Widget line(
    String left,
    String right, {
    bool bold = false,
    double size = 9,
  }) {
    final style = pw.TextStyle(
      fontSize: size,
      fontWeight: bold ? pw.FontWeight.bold : pw.FontWeight.normal,
    );
    return pw.Row(
      mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
      crossAxisAlignment: pw.CrossAxisAlignment.start,
      children: [
        pw.Expanded(child: pw.Text(left, style: style)),
        pw.SizedBox(width: 6),
        pw.Text(right, style: style),
      ],
    );
  }

  final rule = pw.Divider(
    thickness: 0.5,
    height: 8,
    borderStyle: pw.BorderStyle.dashed,
  );
  final gross = order.items.fold<int>(
    0,
    (a, i) => a + i.unitPrice * i.quantity,
  );
  final discounts = order.lineDiscountTotal + order.orderDiscount;

  doc.addPage(
    pw.Page(
      pageFormat: PdfPageFormat.roll80.copyWith(
        marginLeft: 8,
        marginRight: 8,
        marginTop: 8,
        marginBottom: 12,
      ),
      build: (context) => pw.Column(
        crossAxisAlignment: pw.CrossAxisAlignment.stretch,
        children: [
          pw.Text(
            order.storeName,
            textAlign: pw.TextAlign.center,
            style: pw.TextStyle(fontSize: 13, fontWeight: pw.FontWeight.bold),
          ),
          if (order.storeAddress != null && order.storeAddress!.isNotEmpty)
            pw.Text(
              order.storeAddress!,
              textAlign: pw.TextAlign.center,
              style: const pw.TextStyle(fontSize: 8),
            ),
          if (order.storePhone != null && order.storePhone!.isNotEmpty)
            pw.Text(
              t.pdfTel(order.storePhone!),
              textAlign: pw.TextAlign.center,
              style: const pw.TextStyle(fontSize: 8),
            ),
          rule,
          line(t.pdfReceipt, order.code, bold: true),
          line(t.pdfDate, _dateTime(order.createdAt)),
          if (order.cashierName != null) line(t.pdfCashier, order.cashierName!),
          if (order.customerName != null)
            line(t.pdfCustomer, order.customerName!),
          if (order.status == OrderStatus.cancelled)
            pw.Container(
              margin: const pw.EdgeInsets.symmetric(vertical: 4),
              padding: const pw.EdgeInsets.all(3),
              decoration: pw.BoxDecoration(border: pw.Border.all(width: 0.8)),
              child: pw.Text(
                t.pdfCancelled,
                textAlign: pw.TextAlign.center,
                style: pw.TextStyle(
                  fontSize: 10,
                  fontWeight: pw.FontWeight.bold,
                ),
              ),
            ),
          rule,
          for (final i in order.items) ...[
            pw.Text(i.displayName, style: const pw.TextStyle(fontSize: 9)),
            line(
              '${i.quantity} × ${formatVnd(i.unitPrice)}',
              formatVnd(i.unitPrice * i.quantity),
              size: 8.5,
            ),
            if (i.lineDiscount > 0)
              line(
                t.pdfLineDiscount,
                '−${formatVnd(i.lineDiscount)}',
                size: 8.5,
              ),
          ],
          rule,
          line(t.pdfSubtotal, formatVnd(gross)),
          if (discounts > 0) line(t.pdfDiscounts, '−${formatVnd(discounts)}'),
          line(t.pdfTotal, formatVnd(order.total), bold: true, size: 12),
          line(t.pdfInclVat, formatVnd(order.vatTotal), size: 8),
          if (order.deliveryFee > 0) ...[
            line(t.webOrderFee, formatVnd(order.deliveryFee)),
            line(
              t.pdfTotalWithDelivery,
              formatVnd(order.total + order.deliveryFee),
              bold: true,
            ),
          ],
          rule,
          for (final p in order.payments)
            line(
              p.reference == null
                  ? p.method.localized(t)
                  : '${p.method.localized(t)} (${p.reference})',
              formatVnd(p.tendered),
            ),
          if (order.changeDue > 0)
            line(t.paymentChange, formatVnd(order.changeDue)),
          if (order.returns.isNotEmpty) ...[
            rule,
            for (final r in order.returns)
              line(t.pdfReturned(r.code), '−${formatVnd(r.refundAmount)}'),
          ],
          rule,
          pw.Text(
            t.pdfThanks,
            textAlign: pw.TextAlign.center,
            style: const pw.TextStyle(fontSize: 9),
          ),
        ],
      ),
    ),
  );
  return doc.save();
}
