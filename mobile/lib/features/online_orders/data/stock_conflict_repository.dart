import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../../../core/network/paginated.dart';
import '../domain/stock_conflict.dart';

class StockConflictRepository {
  const StockConflictRepository(this._dio);
  final Dio _dio;

  /// Open conflicts of a store, newest first.
  Future<List<StockConflict>> open(int storeId) async => Paginated.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>(
        '/stores/$storeId/stock-conflicts',
        queryParameters: {'resolved': 0, 'per_page': 100},
      ),
    ),
    StockConflict.fromJson,
  ).items;

  Future<void> resolve(int storeId, int id, String note) async {
    await apiRequest<Map<String, dynamic>>(
      () => _dio.post<dynamic>(
        '/stores/$storeId/stock-conflicts/$id/resolve',
        data: {'note': note},
      ),
    );
  }
}
