import '../../../core/network/paginated.dart';
import 'export_record.dart';

abstract class ExportRepository {
  /// Queues an export; [from]/[to] are local days (ignored for stock).
  Future<ExportRecord> request(
    int storeId,
    ExportKind kind, {
    DateTime? from,
    DateTime? to,
  });

  Future<Paginated<ExportRecord>> list();

  /// A signed download link for a ready export (valid for a few minutes).
  Future<ExportLink> link(int id);
}
