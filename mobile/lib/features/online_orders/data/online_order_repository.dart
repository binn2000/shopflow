import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../../../core/network/paginated.dart';
import '../domain/online_order.dart';

class OnlineOrderRepository {
  const OnlineOrderRepository(this._dio);
  final Dio _dio;

  Future<Paginated<OnlineOrder>> list(
    int storeId, {
    String? status,
    String? queue,
    int page = 1,
  }) async => Paginated.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>(
        '/stores/$storeId/online-orders',
        queryParameters: {'page': page, 'status': ?status, 'queue': ?queue},
      ),
    ),
    OnlineOrder.fromJson,
  );

  Future<OnlineOrder> confirmPayment(int storeId, int id) =>
      _post(storeId, id, 'confirm-payment');

  Future<OnlineOrder> complete(int storeId, int id) =>
      _post(storeId, id, 'complete');

  Future<OnlineOrder> cancel(int storeId, int id, String reason) =>
      _post(storeId, id, 'cancel', {'reason': reason});

  /// [method] is `cash` or `bank_transfer`.
  Future<OnlineOrder> refund(int storeId, int id, String method, String note) =>
      _post(storeId, id, 'refund', {'method': method, 'note': note});

  Future<OnlineOrder> _post(
    int storeId,
    int id,
    String action, [
    Map<String, dynamic>? data,
  ]) async => OnlineOrder.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.post<dynamic>(
        '/stores/$storeId/online-orders/$id/$action',
        data: data,
      ),
    ),
  );
}
