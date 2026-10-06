import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../../../core/network/paginated.dart';
import '../domain/catalog.dart';

/// REST repository for a catalog resource at [path] (e.g. '/categories').
/// Thin feature: data source and repository are merged on purpose.
class CatalogApiRepository<T extends CatalogItem>
    implements CatalogRepository<T> {
  const CatalogApiRepository(this._dio, this.path, this.fromJson);

  final Dio _dio;
  final String path;
  final T Function(Map<String, dynamic>) fromJson;

  @override
  Future<Paginated<T>> list({String? query, int page = 1}) async {
    final data = await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>(
        path,
        queryParameters: {
          'page': page,
          'per_page': 100,
          if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
        },
      ),
    );
    return Paginated.fromJson(data, fromJson);
  }

  @override
  Future<T> create(CatalogInput input) async => fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.post<dynamic>(path, data: input.toJson()),
    ),
  );

  @override
  Future<T> update(int id, CatalogInput input) async => fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.patch<dynamic>('$path/$id', data: input.toJson()),
    ),
  );

  @override
  Future<void> delete(int id) async {
    await apiRequest<dynamic>(() => _dio.delete<dynamic>('$path/$id'));
  }
}
