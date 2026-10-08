import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../domain/report_repository.dart';
import '../domain/reports.dart';

class ReportRepositoryImpl implements ReportRepository {
  const ReportRepositoryImpl(this._dio);
  final Dio _dio;

  static String _day(DateTime d) =>
      '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  Future<Map<String, dynamic>> _get(
    String path, [
    Map<String, dynamic>? query,
  ]) => apiRequest<Map<String, dynamic>>(
    () => _dio.get<dynamic>(path, queryParameters: query),
  );

  @override
  Future<Dashboard> dashboard(int storeId) async =>
      Dashboard.fromJson(await _get('/stores/$storeId/dashboard'));

  @override
  Future<SalesReport> sales(
    int storeId, {
    required DateTime from,
    required DateTime to,
  }) async => SalesReport.fromJson(
    await _get('/stores/$storeId/reports/sales', {
      'from': _day(from),
      'to': _day(to),
    }),
  );

  @override
  Future<PurchaseReport> purchases(
    int storeId, {
    required DateTime from,
    required DateTime to,
  }) async => PurchaseReport.fromJson(
    await _get('/stores/$storeId/reports/purchases', {
      'from': _day(from),
      'to': _day(to),
    }),
  );

  @override
  Future<StockReport> stock(int storeId) async =>
      StockReport.fromJson(await _get('/stores/$storeId/reports/stock'));
}
