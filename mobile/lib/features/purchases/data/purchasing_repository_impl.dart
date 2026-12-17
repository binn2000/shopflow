import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../../../core/network/paginated.dart';
import '../domain/payables.dart';
import '../domain/purchase_order.dart';
import '../domain/purchasing_repository.dart';
import '../domain/supplier.dart';

class PurchasingRepositoryImpl implements PurchasingRepository {
  const PurchasingRepositoryImpl(this._dio);
  final Dio _dio;

  Future<Map<String, dynamic>> _map(
    Future<Response<dynamic>> Function() request,
  ) => apiRequest<Map<String, dynamic>>(request);

  @override
  Future<Paginated<Supplier>> suppliers({String? query, bool? active}) async =>
      Paginated.fromJson(
        await _map(
          () => _dio.get<dynamic>(
            '/suppliers',
            queryParameters: {
              'per_page': 100,
              if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
              if (active != null) 'is_active': active ? 1 : 0,
            },
          ),
        ),
        Supplier.fromJson,
      );

  @override
  Future<Supplier> createSupplier(SupplierInput input) async =>
      Supplier.fromJson(
        await _map(
          () => _dio.post<dynamic>('/suppliers', data: input.toJson()),
        ),
      );

  @override
  Future<Supplier> updateSupplier(int id, SupplierInput input) async =>
      Supplier.fromJson(
        await _map(
          () => _dio.patch<dynamic>('/suppliers/$id', data: input.toJson()),
        ),
      );

  @override
  Future<void> deleteSupplier(int id) async {
    await apiRequest<dynamic>(() => _dio.delete<dynamic>('/suppliers/$id'));
  }

  String _po(int storeId, [String suffix = '']) =>
      '/stores/$storeId/purchase-orders$suffix';

  @override
  Future<Paginated<PurchaseOrder>> purchaseOrders(
    int storeId, {
    bool open = false,
    int page = 1,
  }) async => Paginated.fromJson(
    await _map(
      () => _dio.get<dynamic>(
        _po(storeId),
        queryParameters: {'page': page, if (open) 'open': 1},
      ),
    ),
    PurchaseOrder.fromJson,
  );

  @override
  Future<PurchaseOrder> purchaseOrder(int storeId, int id) async =>
      PurchaseOrder.fromJson(
        await _map(() => _dio.get<dynamic>(_po(storeId, '/$id'))),
      );

  @override
  Future<PurchaseOrder> createPurchaseOrder(
    int storeId, {
    required int supplierId,
    required List<PurchaseLineInput> lines,
    String? expectedAt,
    String? note,
  }) async => PurchaseOrder.fromJson(
    await _map(
      () => _dio.post<dynamic>(
        _po(storeId),
        data: {
          'supplier_id': supplierId,
          'expected_at': expectedAt,
          'note': (note == null || note.trim().isEmpty) ? null : note.trim(),
          'items': [for (final l in lines) l.toJson()],
        },
      ),
    ),
  );

  @override
  Future<PurchaseOrder> updatePurchaseOrder(
    int storeId,
    int id, {
    required int supplierId,
    required List<PurchaseLineInput> lines,
    String? expectedAt,
    String? note,
  }) async => PurchaseOrder.fromJson(
    await _map(
      () => _dio.patch<dynamic>(
        _po(storeId, '/$id'),
        data: {
          'supplier_id': supplierId,
          'expected_at': expectedAt,
          'note': (note == null || note.trim().isEmpty) ? null : note.trim(),
          'items': [for (final l in lines) l.toJson()],
        },
      ),
    ),
  );

  @override
  Future<PurchaseOrder> place(int storeId, int id) async =>
      PurchaseOrder.fromJson(
        await _map(() => _dio.post<dynamic>(_po(storeId, '/$id/place'))),
      );

  @override
  Future<PurchaseOrder> receive(
    int storeId,
    int id,
    List<ReceiveLineInput> lines, {
    String? note,
  }) async => PurchaseOrder.fromJson(
    await _map(
      () => _dio.post<dynamic>(
        _po(storeId, '/$id/receive'),
        data: {
          'items': [for (final l in lines) l.toJson()],
          'note': (note == null || note.trim().isEmpty) ? null : note.trim(),
        },
      ),
    ),
  );

  @override
  Future<PurchaseOrder> cancel(int storeId, int id, String reason) async =>
      PurchaseOrder.fromJson(
        await _map(
          () => _dio.post<dynamic>(
            _po(storeId, '/$id/cancel'),
            data: {'reason': reason},
          ),
        ),
      );

  @override
  Future<PurchaseOrder> close(int storeId, int id, String reason) async =>
      PurchaseOrder.fromJson(
        await _map(
          () => _dio.post<dynamic>(
            _po(storeId, '/$id/close'),
            data: {'reason': reason},
          ),
        ),
      );

  @override
  Future<SupplierReturn> returnToSupplier(
    int storeId,
    int orderId,
    List<SupplierReturnLine> lines,
    String reason,
  ) async => SupplierReturn.fromJson(
    await _map(
      () => _dio.post<dynamic>(
        _po(storeId, '/$orderId/returns'),
        data: {
          'items': [for (final l in lines) l.toJson()],
          'reason': reason,
        },
      ),
    ),
  );

  @override
  Future<PayablesOverview> payables({bool owingOnly = false}) async =>
      PayablesOverview.fromJson(
        await _map(
          () => _dio.get<dynamic>(
            '/payables',
            queryParameters: {if (owingOnly) 'owing': 1},
          ),
        ),
      );

  @override
  Future<SupplierAccount> supplierAccount(int supplierId) async =>
      SupplierAccount.fromJson(
        await _map(() => _dio.get<dynamic>('/suppliers/$supplierId/payables')),
      );

  @override
  Future<void> paySupplier(int supplierId, SupplierPaymentInput input) async {
    await _map(
      () => _dio.post<dynamic>(
        '/suppliers/$supplierId/payments',
        data: input.toJson(),
      ),
    );
  }

  @override
  Future<void> updateSupplierPayment(
    int supplierId,
    int paymentId,
    SupplierPaymentInput input,
  ) async {
    await _map(
      () => _dio.patch<dynamic>(
        '/suppliers/$supplierId/payments/$paymentId',
        data: {
          'amount': input.amount,
          'method': input.method,
          'reference': input.reference?.trim().isEmpty ?? true
              ? null
              : input.reference!.trim(),
          'note': input.note?.trim().isEmpty ?? true
              ? null
              : input.note!.trim(),
        },
      ),
    );
  }

  @override
  Future<void> voidSupplierPayment(
    int supplierId,
    int paymentId,
    String reason,
  ) async {
    await _map(
      () => _dio.post<dynamic>(
        '/suppliers/$supplierId/payments/$paymentId/void',
        data: {'reason': reason},
      ),
    );
  }
}
