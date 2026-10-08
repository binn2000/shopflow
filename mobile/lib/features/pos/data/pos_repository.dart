import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../domain/cart.dart';

class PosRepository {
  const PosRepository(this._dio);
  final Dio _dio;

  Future<PosConfig> config() async => PosConfig.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>('/pos/config'),
    ),
  );

  /// Manager/Owner credentials typed on this device. 422 when they cannot approve.
  Future<DiscountApprovalGrant> approveDiscount(
    String email,
    String password,
  ) async {
    final data = await apiRequest<Map<String, dynamic>>(
      () => _dio.post<dynamic>(
        '/pos/discount-approvals',
        data: {'email': email.trim(), 'password': password},
      ),
    );
    return DiscountApprovalGrant(
      token: data['token'] as String,
      approverName:
          (data['approver'] as Map<String, dynamic>)['name'] as String,
      expiresAt: DateTime.parse(data['expires_at'] as String).toLocal(),
    );
  }
}
