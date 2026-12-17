import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../../../core/network/paginated.dart';
import '../domain/staff.dart';

class StaffRepositoryImpl implements StaffRepository {
  const StaffRepositoryImpl(this._dio);
  final Dio _dio;

  @override
  Future<Paginated<StaffMember>> list({
    String? query,
    String? role,
    int page = 1,
  }) async => Paginated.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.get<dynamic>(
        '/staff',
        queryParameters: {
          'page': page,
          if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
          'role': ?role,
        },
      ),
    ),
    StaffMember.fromJson,
  );

  @override
  Future<List<RoleOption>> roles() async {
    final data = await apiRequest<List<dynamic>>(
      () => _dio.get<dynamic>('/staff/roles'),
    );
    return [
      for (final r in data.cast<Map<String, dynamic>>()) RoleOption.fromJson(r),
    ];
  }

  @override
  Future<StaffMember> create(StaffInput input) async => StaffMember.fromJson(
    await apiRequest<Map<String, dynamic>>(
      () => _dio.post<dynamic>('/staff', data: input.toJson()),
    ),
  );

  @override
  Future<StaffMember> update(int id, StaffInput input) async =>
      StaffMember.fromJson(
        await apiRequest<Map<String, dynamic>>(
          () => _dio.patch<dynamic>('/staff/$id', data: input.toJson()),
        ),
      );

  @override
  Future<void> delete(int id) async {
    await apiRequest<dynamic>(() => _dio.delete<dynamic>('/staff/$id'));
  }
}
