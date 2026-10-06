import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';

/// Raw HTTP calls for /products; returns envelope `data` maps.
class ProductRemoteDataSource {
  const ProductRemoteDataSource(this._dio);
  final Dio _dio;

  Future<Map<String, dynamic>> list(Map<String, dynamic> query) =>
      apiRequest(() => _dio.get<dynamic>('/products', queryParameters: query));

  Future<Map<String, dynamic>> get(int id) =>
      apiRequest(() => _dio.get<dynamic>('/products/$id'));

  Future<Map<String, dynamic>> create(Map<String, dynamic> body) =>
      apiRequest(() => _dio.post<dynamic>('/products', data: body));

  Future<Map<String, dynamic>> update(int id, Map<String, dynamic> body) =>
      apiRequest(() => _dio.patch<dynamic>('/products/$id', data: body));

  Future<void> delete(int id) =>
      apiRequest<dynamic>(() => _dio.delete<dynamic>('/products/$id'));

  Future<Map<String, dynamic>> createVariant(
    int productId,
    Map<String, dynamic> body,
  ) => apiRequest(
    () => _dio.post<dynamic>('/products/$productId/variants', data: body),
  );

  Future<Map<String, dynamic>> updateVariant(
    int productId,
    int variantId,
    Map<String, dynamic> body,
  ) => apiRequest(
    () => _dio.patch<dynamic>(
      '/products/$productId/variants/$variantId',
      data: body,
    ),
  );

  Future<void> deleteVariant(int productId, int variantId) =>
      apiRequest<dynamic>(
        () => _dio.delete<dynamic>('/products/$productId/variants/$variantId'),
      );

  Future<Map<String, dynamic>> lookup(String code) => apiRequest(
    () => _dio.get<dynamic>(
      '/variants/lookup',
      queryParameters: {'code': code.trim()},
    ),
  );
}
