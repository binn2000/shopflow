import '../../../l10n/app_localizations.dart';

/// What the company owes its suppliers (ADR-027): goods received − goods sent back − payments.
/// All figures come from the server; money is integer VND.
class SupplierReturn {
  const SupplierReturn({
    required this.code,
    required this.total,
    required this.reason,
    required this.createdAt,
  });

  final String code;
  final int total;
  final String reason;
  final DateTime createdAt;

  factory SupplierReturn.fromJson(Map<String, dynamic> j) => SupplierReturn(
    code: j['code'] as String,
    total: j['total'] as int,
    reason: j['reason'] as String? ?? '',
    createdAt: DateTime.parse(j['created_at'] as String).toLocal(),
  );
}

/// A line to send back: [quantity] units of a variant of the order.
class SupplierReturnLine {
  const SupplierReturnLine(this.variantId, this.quantity);
  final int variantId;
  final int quantity;

  Map<String, dynamic> toJson() => {
    'product_variant_id': variantId,
    'quantity': quantity,
  };
}

enum LedgerEntryType {
  goodsReceipt('goods_receipt', 'Goods received'),
  supplierReturn('supplier_return', 'Goods returned'),
  supplierPayment('supplier_payment', 'Payment');

  const LedgerEntryType(this.value, this.label);
  final String value;
  final String label;

  String localized(AppLocalizations l) => switch (this) {
    goodsReceipt => l.ledgerGoodsReceived,
    supplierReturn => l.ledgerGoodsReturned,
    supplierPayment => l.ledgerPayment,
  };

  static LedgerEntryType parse(String v) => values.firstWhere(
    (t) => t.value == v,
    orElse: () => LedgerEntryType.goodsReceipt,
  );
}

class LedgerEntry {
  const LedgerEntry({
    required this.type,
    required this.id,
    required this.code,
    required this.date,
    required this.amount,
    this.purchaseOrderCode,
    this.note,
    this.method,
    this.reference,
    this.voided = false,
    this.voidReason,
  });

  final LedgerEntryType type;
  final int id;
  final String code;
  final DateTime date;

  /// Positive: we owe more (delivery). Negative: we owe less (return, payment).
  final int amount;
  final String? purchaseOrderCode;
  final String? note;

  /// Payments only: how it was paid, the bank/receipt reference, and whether it was voided (ADR-029).
  final String? method;
  final String? reference;
  final bool voided;
  final String? voidReason;

  bool get isPayment => type == LedgerEntryType.supplierPayment;

  factory LedgerEntry.fromJson(Map<String, dynamic> j) => LedgerEntry(
    type: LedgerEntryType.parse(j['type'] as String),
    id: j['id'] as int,
    code: j['code'] as String? ?? '',
    date: DateTime.parse(j['date'] as String).toLocal(),
    amount: j['amount'] as int,
    purchaseOrderCode:
        (j['purchase_order'] as Map<String, dynamic>?)?['code'] as String?,
    note: j['note'] as String?,
    method: j['method'] as String?,
    reference: j['reference'] as String?,
    voided: j['voided'] as bool? ?? false,
    voidReason: j['void_reason'] as String?,
  );
}

/// One supplier's account in the overview list.
class SupplierBalance {
  const SupplierBalance({
    required this.supplierId,
    required this.name,
    required this.received,
    required this.returned,
    required this.paid,
    required this.balance,
  });

  final int supplierId;
  final String name;
  final int received;
  final int returned;
  final int paid;
  final int balance;

  factory SupplierBalance.fromJson(Map<String, dynamic> j) {
    final s = j['supplier'] as Map<String, dynamic>;
    return SupplierBalance(
      supplierId: s['id'] as int,
      name: s['name'] as String,
      received: j['received'] as int,
      returned: j['returned'] as int,
      paid: j['paid'] as int,
      balance: j['balance'] as int,
    );
  }
}

class PayablesOverview {
  const PayablesOverview({required this.suppliers, required this.totalOwed});
  final List<SupplierBalance> suppliers;
  final int totalOwed;

  factory PayablesOverview.fromJson(Map<String, dynamic> j) => PayablesOverview(
    suppliers: [
      for (final s in (j['suppliers'] as List<dynamic>))
        SupplierBalance.fromJson(s as Map<String, dynamic>),
    ],
    totalOwed: j['total_owed'] as int,
  );
}

/// The account of one supplier: the figures and the ledger (newest first).
class SupplierAccount {
  const SupplierAccount({
    required this.supplierId,
    required this.name,
    required this.received,
    required this.returned,
    required this.paid,
    required this.balance,
    required this.ledger,
  });

  final int supplierId;
  final String name;
  final int received;
  final int returned;
  final int paid;
  final int balance;
  final List<LedgerEntry> ledger;

  factory SupplierAccount.fromJson(Map<String, dynamic> j) {
    final s = j['supplier'] as Map<String, dynamic>;
    return SupplierAccount(
      supplierId: s['id'] as int,
      name: s['name'] as String,
      received: j['received'] as int,
      returned: j['returned'] as int,
      paid: j['paid'] as int,
      balance: j['balance'] as int,
      ledger: [
        for (final e in (j['ledger'] as List<dynamic>))
          LedgerEntry.fromJson(e as Map<String, dynamic>),
      ],
    );
  }
}

/// A payment to record. [method] is `cash` or `bank_transfer`.
class SupplierPaymentInput {
  const SupplierPaymentInput({
    required this.amount,
    required this.method,
    this.reference,
    this.note,
  });
  final int amount;
  final String method;
  final String? reference;
  final String? note;

  Map<String, dynamic> toJson() => {
    'amount': amount,
    'method': method,
    if (reference != null && reference!.trim().isNotEmpty)
      'reference': reference!.trim(),
    if (note != null && note!.trim().isNotEmpty) 'note': note!.trim(),
  };
}
