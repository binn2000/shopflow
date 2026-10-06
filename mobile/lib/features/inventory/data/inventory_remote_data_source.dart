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

  Future<Map<String, dynamic>> transfers(
    int storeId,
    Map<String, dynamic> query,
  ) => apiRequest(
    () => _dio.get<dynamic>(
      '/stores/$storeId/stock-transfers',
      queryParameters: query,
    ),
  );

  Future<Map<String, dynamic>> transfer(int storeId, int id) => apiRequest(
    () => _dio.get<dynamic>('/stores/$storeId/stock-transfers/$id'),
  );

  Future<List<dynamic>> destinations(int storeId) => apiRequest(
    () => _dio.get<dynamic>('/stores/$storeId/transfer-destinations'),
  );

  Future<Map<String, dynamic>> send(int storeId, Map<String, dynamic> body) =>
      apiRequest(
        () =>
            _dio.post<dynamic>('/stores/$storeId/stock-transfers', data: body),
      );

  Future<Map<String, dynamic>> receive(
    int storeId,
    int id,
    Map<String, dynamic> body,
  ) => apiRequest(
    () => _dio.post<dynamic>(
      '/stores/$storeId/stock-transfers/$id/receive',
      data: body,
    ),
  );

  Future<Map<String, dynamic>> cancel(
    int storeId,
    int id,
    Map<String, dynamic> body,
  ) => apiRequest(
    () => _dio.post<dynamic>(
      '/stores/$storeId/stock-transfers/$id/cancel',
      data: body,
    ),
  );
}
