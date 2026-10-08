import 'reports.dart';

abstract class ReportRepository {
  Future<Dashboard> dashboard(int storeId);

  /// [from] / [to] are local days, inclusive.
  Future<SalesReport> sales(
    int storeId, {
    required DateTime from,
    required DateTime to,
  });
  Future<PurchaseReport> purchases(
    int storeId, {
    required DateTime from,
    required DateTime to,
  });
  Future<StockReport> stock(int storeId);
}
