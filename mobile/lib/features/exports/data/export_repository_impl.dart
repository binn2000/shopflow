import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../../../core/network/paginated.dart';
import '../domain/export_record.dart';
import '../domain/export_repository.dart';

class ExportRepositoryImpl implements ExportRepository {
  const ExportRepositoryImpl(this._dio);
  final Dio _dio;

  static String _day(DateTime d) =>
      '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  @override
  Future<ExportRecord> request(
    int storeId,
    ExportKind kind, {
    DateTime? from,
    DateTime? to,
  }) async => ExportRecord.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.post<dynamic>(
        '/stores/$storeId/exports',
        data: {
          'type': kind.value,
          if (kind.hasPeriod && from != null) 'from': _day(from),
          if (kind.hasPeriod && to != null) 'to': _day(to),
        },
      ),
    ),
  );

  @override
  Future<Paginated<ExportRecord>> list() async => Paginated.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>('/exports', queryParameters: {'per_page': 50}),
    ),
    ExportRecord.fromJson,
  );

  @override
  Future<ExportLink> link(int id) async => ExportLink.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>('/exports/$id/link'),
    ),
  );
}
