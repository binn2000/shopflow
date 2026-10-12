import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../../../core/network/paginated.dart';
import '../../orders/domain/order.dart';
import '../domain/customer.dart';
import '../domain/customer_history.dart';
import '../domain/customer_repository.dart';

/// Thin CRUD feature: data source merged into the repository.
class CustomerRepositoryImpl implements CustomerRepository {
  const CustomerRepositoryImpl(this._dio);
  final Dio _dio;

  @override
  Future<Paginated<Customer>> list({String? query, int page = 1}) async {
    final q = query?.trim();
    final data = await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>(
        '/customers',
        queryParameters: {
          'page': page,
          'per_page': 50,
          if (q != null && q.isNotEmpty) 'q': q,
        },
      ),
    );
    return Paginated.fromJson(data, Customer.fromJson);
  }

  @override
  Future<Paginated<Order>> orders(int customerId, {int page = 1}) async =>
      Paginated.fromJson(
        await apiRequest<Map<String, dynamic>>(
          () => _dio.get<dynamic>(
            '/customers/$customerId/orders',
            queryParameters: {'page': page},
          ),
        ),
        Order.fromJson,
      );

  @override
  Future<CustomerSummary> summary(int customerId) async =>
      CustomerSummary.fromJson(
        await apiRequest<Map<String, dynamic>>(
          () => _dio.get<dynamic>('/customers/$customerId/summary'),
        ),
      );

  @override
  Future<Customer> create(CustomerInput input) async => Customer.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.post<dynamic>('/customers', data: input.toJson()),
    ),
  );

  @override
  Future<Customer> update(int id, CustomerInput input) async =>
      Customer.fromJson(
        await apiRequest<Map<String, dynamic>>(
          () => _dio.patch<dynamic>('/customers/$id', data: input.toJson()),
        ),
      );

  @override
  Future<void> delete(int id) async {
    await apiRequest<dynamic>(() => _dio.delete<dynamic>('/customers/$id'));
  }
}
