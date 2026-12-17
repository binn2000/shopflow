import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../../../core/network/paginated.dart';
import '../domain/cash_shift.dart';

class CashRepositoryImpl implements CashRepository {
  const CashRepositoryImpl(this._dio);
  final Dio _dio;

  String _path(int storeId, [String suffix = '']) =>
      '/stores/$storeId/cash-shifts$suffix';

  @override
  Future<CashShift?> current(int storeId) async {
    // The API answers with an empty object when the drawer is closed.
    final data = await apiRequest<Object?>(
      () => _dio.get<dynamic>(_path(storeId, '/current')),
    );
    return data is Map<String, dynamic> && data.isNotEmpty
        ? CashShift.fromJson(data)
        : null;
  }

  @override
  Future<Paginated<CashShift>> history(int storeId, {int page = 1}) async =>
      Paginated.fromJson(
        await apiRequest<Map<String, dynamic>>(
          () => _dio.get<dynamic>(
            _path(storeId),
            queryParameters: {'page': page, 'status': 'closed'},
          ),
        ),
        CashShift.fromJson,
      );

  @override
  Future<CashShift> shift(int storeId, int id) async => CashShift.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>(_path(storeId, '/$id')),
    ),
  );

  @override
  Future<CashShift> open(int storeId, int openingFloat, {String? note}) async =>
      CashShift.fromJson(
        await apiRequest<Map<String, dynamic>>(
          () => _dio.post<dynamic>(
            _path(storeId),
            data: {
              'opening_float': openingFloat,
              if (note != null && note.trim().isNotEmpty) 'note': note.trim(),
            },
          ),
        ),
      );

  @override
  Future<CashShift> movement(
    int storeId,
    int shiftId, {
    required CashMovementType type,
    required int amount,
    required String reason,
  }) async => CashShift.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.post<dynamic>(
        _path(storeId, '/$shiftId/movements'),
        data: {'type': type.value, 'amount': amount, 'reason': reason},
      ),
    ),
  );

  @override
  Future<CashShift> close(
    int storeId,
    int shiftId, {
    required int countedCash,
    String? note,
  }) async => CashShift.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.post<dynamic>(
        _path(storeId, '/$shiftId/close'),
        data: {
          'counted_cash': countedCash,
          if (note != null && note.trim().isNotEmpty) 'note': note.trim(),
        },
      ),
    ),
  );
}
