import '../../../l10n/app_localizations.dart';

/// A CSV export requested by the user (TASK-028). The file is built in the background;
/// the status moves pending → processing → ready | failed.
enum ExportStatus {
  pending('Waiting'),
  processing('Preparing'),
  ready('Ready'),
  failed('Failed');

  const ExportStatus(this.label);
  final String label;

  String localized(AppLocalizations l) => switch (this) {
    pending => l.exportStatusPending,
    processing => l.exportStatusProcessing,
    ready => l.exportStatusReady,
    failed => l.exportStatusFailed,
  };

  static ExportStatus parse(String v) =>
      values.firstWhere((s) => s.name == v, orElse: () => ExportStatus.pending);
}

/// What can be exported (API values).
enum ExportKind {
  orders('orders', 'Orders', true),
  purchaseOrders('purchase_orders', 'Purchase orders', true),
  stock('stock', 'Stock', false);

  const ExportKind(this.value, this.label, this.hasPeriod);
  final String value;
  final String label;

  String localized(AppLocalizations l) => switch (this) {
    orders => l.exportKindOrders,
    purchaseOrders => l.exportKindPurchaseOrders,
    stock => l.exportKindStock,
  };

  /// Stock is a snapshot of now; the others cover a range of days.
  final bool hasPeriod;
}

class ExportRecord {
  const ExportRecord({
    required this.id,
    required this.typeLabel,
    required this.status,
    required this.storeName,
    required this.createdAt,
    required this.downloadable,
    this.fileName,
    this.from,
    this.to,
    this.rows,
    this.size,
    this.error,
  });

  final int id;
  final String typeLabel;
  final ExportStatus status;
  final String storeName;
  final DateTime createdAt;
  final bool downloadable;
  final String? fileName;
  final String? from;
  final String? to;
  final int? rows;
  final int? size;
  final String? error;

  /// The export type in the active language (the server sends the English name).
  String localizedType(AppLocalizations l) {
    for (final k in ExportKind.values) {
      if (k.label == typeLabel) return k.localized(l);
    }
    return typeLabel;
  }

  factory ExportRecord.fromJson(Map<String, dynamic> j) => ExportRecord(
    id: j['id'] as int,
    typeLabel: j['type_label'] as String,
    status: ExportStatus.parse(j['status'] as String),
    storeName: (j['store'] as Map<String, dynamic>)['name'] as String,
    createdAt: DateTime.parse(j['created_at'] as String).toLocal(),
    downloadable: j['downloadable'] as bool? ?? false,
    fileName: j['file_name'] as String?,
    from: j['from'] as String?,
    to: j['to'] as String?,
    rows: j['rows'] as int?,
    size: j['size'] as int?,
    error: j['error'] as String?,
  );
}

/// A short-lived signed URL; opening it downloads the CSV.
class ExportLink {
  const ExportLink({required this.url, required this.fileName});
  final Uri url;
  final String fileName;

  factory ExportLink.fromJson(Map<String, dynamic> j) => ExportLink(
    url: Uri.parse(j['url'] as String),
    fileName: j['file_name'] as String,
  );
}
