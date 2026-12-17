import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../../../core/network/paged_list.dart';
import '../../../core/network/paginated.dart';
import '../data/staff_repository_impl.dart';
import '../domain/staff.dart';

typedef StaffFilter = ({String query, String? role});

final staffRepositoryProvider = Provider<StaffRepository>(
  (ref) => StaffRepositoryImpl(ref.watch(dioProvider)),
);

final staffRolesProvider = FutureProvider.autoDispose<List<RoleOption>>(
  (ref) => ref.watch(staffRepositoryProvider).roles(),
);

/// The company's staff, loaded page by page.
final staffListProvider = AsyncNotifierProvider.autoDispose
    .family<StaffListNotifier, PagedList<StaffMember>, StaffFilter>(
      StaffListNotifier.new,
    );

class StaffListNotifier
    extends AutoDisposeFamilyAsyncNotifier<PagedList<StaffMember>, StaffFilter>
    with PagedLoading<StaffMember> {
  @override
  Future<PagedList<StaffMember>> build(StaffFilter arg) => loadFirstPage();

  @override
  Future<Paginated<StaffMember>> fetchPage(int page) => ref
      .read(staffRepositoryProvider)
      .list(query: arg.query, role: arg.role, page: page);
}

/// Mutations; the list reloads afterwards.
final staffActionsProvider = Provider<StaffActions>(StaffActions.new);

class StaffActions {
  StaffActions(this._ref);
  final Ref _ref;

  StaffRepository get _repo => _ref.read(staffRepositoryProvider);

  Future<StaffMember> create(StaffInput input) => _after(_repo.create(input));

  Future<StaffMember> update(int id, StaffInput input) =>
      _after(_repo.update(id, input));

  Future<void> delete(int id) async {
    await _repo.delete(id);
    _ref.invalidate(staffListProvider);
  }

  Future<StaffMember> _after(Future<StaffMember> op) async {
    final member = await op;
    _ref.invalidate(staffListProvider);
    return member;
  }
}
