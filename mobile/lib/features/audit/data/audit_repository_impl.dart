import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../../../core/network/paginated.dart';
import '../domain/audit_log.dart';

class AuditRepositoryImpl implements AuditRepository {
  const AuditRepositoryImpl(this._dio);
  final Dio _dio;

  @override
  Future<Paginated<AuditEntry>> list({
    String? query,
    String? event,
    int page = 1,
  }) async => Paginated.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>(
        '/audit-logs',
        queryParameters: {
          'page': page,
          if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
          'event': ?event,
        },
      ),
    ),
    AuditEntry.fromJson,
  );

  @override
  Future<List<AuditEventOption>> events() async {
    final data = await apiRequest<List<dynamic>>(
      () => _dio.get<dynamic>('/audit-logs/events'),
    );
    return [
      for (final e in data.cast<Map<String, dynamic>>())
        AuditEventOption(e['value'] as String, e['label'] as String),
    ];
  }
}
