import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../../../core/network/paginated.dart';
import '../domain/category.dart';
import '../domain/category_repository.dart';

/// Thin feature: the remote data source and repository are merged on purpose.
class CategoryRepositoryImpl implements CategoryRepository {
  const CategoryRepositoryImpl(this._dio);
  final Dio _dio;

  @override
  Future<Paginated<Category>> list({String? query, int page = 1}) async {
    final data = await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>(
        '/categories',
        queryParameters: {
          'page': page,
          'per_page': 100,
          if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
        },
      ),
    );
    return Paginated.fromJson(data, Category.fromJson);
  }

  @override
  Future<Category> create(CategoryInput input) async => Category.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.post<dynamic>('/categories', data: input.toJson()),
    ),
  );

  @override
  Future<Category> update(int id, CategoryInput input) async =>
      Category.fromJson(
        await apiRequest<Map<String, dynamic>>(
          () => _dio.patch<dynamic>('/categories/$id', data: input.toJson()),
        ),
      );

  @override
  Future<void> delete(int id) async {
    await apiRequest<dynamic>(() => _dio.delete<dynamic>('/categories/$id'));
  }
}
