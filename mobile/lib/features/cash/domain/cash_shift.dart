import '../../../l10n/app_localizations.dart';

import '../../../core/network/paginated.dart';

/// The cash drawer of a store (ADR-031). Money is integer VND; the server works out every figure.
enum CashMovementType {
  payIn('pay_in', 'Pay in'),
  payOut('pay_out', 'Pay out');

  const CashMovementType(this.value, this.label);
  final String value;
  final String label;

  String localized(AppLocalizations l) => switch (this) {
    payIn => l.cashMovePayIn,
    payOut => l.cashMovePayOut,
  };

  static CashMovementType parse(String v) =>
      values.firstWhere((t) => t.value == v, orElse: () => payIn);
}

class CashMovement {
  const CashMovement({
    required this.id,
    required this.type,
    required this.amount,
    required this.reason,
    required this.createdAt,
    this.createdBy,
  });

  final int id;
  final CashMovementType type;
  final int amount;
  final String reason;
  final DateTime createdAt;
  final String? createdBy;

  factory CashMovement.fromJson(Map<String, dynamic> j) => CashMovement(
    id: j['id'] as int,
    type: CashMovementType.parse(j['type'] as String),
    amount: j['amount'] as int,
    reason: j['reason'] as String,
    createdAt: DateTime.parse(j['created_at'] as String).toLocal(),
    createdBy: (j['created_by'] as Map<String, dynamic>?)?['name'] as String?,
  );
}

/// Where the expected cash comes from: float + cash sales − cancelled − refunded + in − out.
class ShiftSummary {
  const ShiftSummary({
    required this.openingFloat,
    required this.cashSales,
    required this.cashCancellations,
    required this.cashReturns,
    required this.payIn,
    required this.payOut,
    required this.expectedCash,
    required this.ordersCount,
    required this.cardSales,
    required this.bankTransferSales,
  });

  final int openingFloat;
  final int cashSales;
  final int cashCancellations;
  final int cashReturns;
  final int payIn;
  final int payOut;
  final int expectedCash;
  final int ordersCount;
  final int cardSales;
  final int bankTransferSales;

  factory ShiftSummary.fromJson(Map<String, dynamic> j) => ShiftSummary(
    openingFloat: j['opening_float'] as int,
    cashSales: j['cash_sales'] as int,
    cashCancellations: j['cash_cancellations'] as int,
    cashReturns: j['cash_returns'] as int,
    payIn: j['pay_in'] as int,
    payOut: j['pay_out'] as int,
    expectedCash: j['expected_cash'] as int,
    ordersCount: j['orders_count'] as int,
    cardSales: j['card_sales'] as int,
    bankTransferSales: j['bank_transfer_sales'] as int,
  );
}

class CashShift {
  const CashShift({
    required this.id,
    required this.code,
    required this.storeId,
    required this.isOpen,
    required this.openedAt,
    required this.openingFloat,
    this.openedBy,
    this.closedBy,
    this.closedAt,
    this.countedCash,
    this.expectedCash,
    this.difference,
    this.closeNote,
    this.summary,
    this.movements = const [],
  });

  final int id;
  final String code;
  final int storeId;
  final bool isOpen;
  final DateTime openedAt;
  final int openingFloat;
  final String? openedBy;
  final String? closedBy;
  final DateTime? closedAt;
  final int? countedCash;
  final int? expectedCash;

  /// counted − expected at closing: negative = cash is missing.
  final int? difference;
  final String? closeNote;
  final ShiftSummary? summary;
  final List<CashMovement> movements;

  factory CashShift.fromJson(Map<String, dynamic> j) {
    String? name(Object? o) => (o as Map<String, dynamic>?)?['name'] as String?;
    return CashShift(
      id: j['id'] as int,
      code: j['code'] as String? ?? '',
      storeId: (j['store'] as Map<String, dynamic>)['id'] as int,
      isOpen: j['status'] == 'open',
      openedAt: DateTime.parse(j['opened_at'] as String).toLocal(),
      openingFloat: j['opening_float'] as int,
      openedBy: name(j['opened_by']),
      closedBy: name(j['closed_by']),
      closedAt: j['closed_at'] == null
          ? null
          : DateTime.parse(j['closed_at'] as String).toLocal(),
      countedCash: j['counted_cash'] as int?,
      expectedCash: j['expected_cash'] as int?,
      difference: j['difference'] as int?,
      closeNote: j['close_note'] as String?,
      summary: j['summary'] == null
          ? null
          : ShiftSummary.fromJson(j['summary'] as Map<String, dynamic>),
      movements: [
        for (final m in (j['movements'] as List<dynamic>? ?? const []))
          CashMovement.fromJson(m as Map<String, dynamic>),
      ],
    );
  }
}

abstract class CashRepository {
  /// The open shift of the store, or null when the drawer is closed.
  Future<CashShift?> current(int storeId);
  Future<Paginated<CashShift>> history(int storeId, {int page});
  Future<CashShift> shift(int storeId, int id);
  Future<CashShift> open(int storeId, int openingFloat, {String? note});
  Future<CashShift> movement(
    int storeId,
    int shiftId, {
    required CashMovementType type,
    required int amount,
    required String reason,
  });
  Future<CashShift> close(
    int storeId,
    int shiftId, {
    required int countedCash,
    String? note,
  });
}
