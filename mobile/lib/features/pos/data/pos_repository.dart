import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../../orders/domain/order.dart';
import '../domain/cart.dart';

class PosRepository {
  const PosRepository(this._dio);
  final Dio _dio;

  Future<PosConfig> config() async => PosConfig.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>('/pos/config'),
    ),
  );

  /// Manager/Owner credentials typed on this device. 422 when they cannot
  /// approve. The token is valid only for this exact sale (store, sale key,
  /// lines and discounts) and only once (ADR-020).
  Future<DiscountApprovalGrant> approveDiscount(
    String email,
    String password,
    Cart cart,
  ) async {
    final data = await apiRequest<Map<String, dynamic>>(
      () => _dio.post<dynamic>(
        '/pos/discount-approvals',
        data: {
          'email': email.trim(),
          'password': password,
          'store_id': cart.storeId,
          'sale_key': cart.saleKey,
          ...cart.toSaleJson(),
        },
      ),
    );
    return DiscountApprovalGrant(
      token: data['token'] as String,
      approverName:
          (data['approver'] as Map<String, dynamic>)['name'] as String,
      expiresAt: DateTime.parse(data['expires_at'] as String).toLocal(),
    );
  }

  /// Checkout (ADR-020). The server prices the sale itself; [Cart.pricing]
  /// total is sent only as `expected_total` (409 if prices changed).
  /// The cart's sale key is the Idempotency-Key: retrying after a timeout
  /// returns the same order instead of charging twice.
  Future<Order> checkout(Cart cart, List<PaymentInput> payments) async =>
      Order.fromJson(
        await apiRequest<Map<String, dynamic>>(
          () => _dio.post<dynamic>(
            '/stores/${cart.storeId}/orders',
            data: {
              ...cart.toSaleJson(),
              'customer_id': cart.customer?.id,
              'expected_total': cart.pricing.total,
              'payments': [for (final p in payments) p.toJson()],
              'discount_approval_token': cart.approval?.token,
            },
            options: Options(headers: {'Idempotency-Key': cart.saleKey}),
          ),
        ),
      );
}
