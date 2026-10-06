import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';

class InventoryRemoteDataSource {
  const InventoryRemoteDataSource(this._dio);
  final Dio _dio;

  Future<Map<String, dynamic>> stock(int storeId, Map<String, dynamic> query) =>
      apiRequest(
        () => _dio.get<dynamic>(
          '/stores/$storeId/inventory',
          queryParameters: query,
        ),
      );

  Future<Map<String, dynamic>> ledger(
    int storeId,
    Map<String, dynamic> query,
  ) => apiRequest(
    () => _dio.get<dynamic>(
      '/stores/$storeId/inventory-transactions',
      queryParameters: query,
    ),
  );

  Future<Map<String, dynamic>> adjust(int storeId, Map<String, dynamic> body) =>
      apiRequest(
        () => _dio.post<dynamic>(
          '/stores/$storeId/stock-adjustments',
          data: body,
        ),
      );
}
