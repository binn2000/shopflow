import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../../../core/network/paginated.dart';
import '../domain/order.dart';
import '../domain/order_repository.dart';

class OrderRepositoryImpl implements OrderRepository {
  const OrderRepositoryImpl(this._dio);
  final Dio _dio;

  @override
  Future<Paginated<Order>> list(
    int storeId, {
    String? query,
    OrderStatus? status,
    bool? needsReview,
    int page = 1,
  }) async => Paginated.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>(
        '/stores/$storeId/orders',
        queryParameters: {
          'page': page,
          if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
          if (status != null) 'status': status.name,
          if (needsReview != null) 'needs_review': needsReview ? 1 : 0,
        },
      ),
    ),
    Order.fromJson,
  );

  @override
  Future<Order> get(int storeId, int id) async => Order.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>('/stores/$storeId/orders/$id'),
    ),
  );

  @override
  Future<Order> review(int storeId, int id, String? note) async =>
      Order.fromJson(
        await apiRequest<Map<String, dynamic>>(
          () => _dio.post<dynamic>(
            '/stores/$storeId/orders/$id/review',
            data: {'note': note},
          ),
        ),
      );

  @override
  Future<OrderReturn> returnItems(
    int storeId,
    int orderId, {
    required List<ReturnLineInput> lines,
    required String reason,
    required PaymentMethod refundMethod,
    required bool restock,
    required String key,
  }) async => OrderReturn.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.post<dynamic>(
        '/stores/$storeId/orders/$orderId/returns',
        data: {
          'lines': [for (final l in lines) l.toJson()],
          'reason': reason,
          'refund_method': refundMethod.value,
          'restock': restock,
        },
        options: Options(headers: {'Idempotency-Key': key}),
      ),
    ),
  );

  @override
  Future<Order> cancel(int storeId, int id, String reason) async =>
      Order.fromJson(
        await apiRequest<Map<String, dynamic>>(
          () => _dio.post<dynamic>(
            '/stores/$storeId/orders/$id/cancel',
            data: {'reason': reason},
          ),
        ),
      );
}
