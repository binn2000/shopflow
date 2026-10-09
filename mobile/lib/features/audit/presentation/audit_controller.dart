import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../../../core/network/paged_list.dart';
import '../../../core/network/paginated.dart';
import '../data/audit_repository_impl.dart';
import '../domain/audit_log.dart';

typedef AuditFilter = ({String query, String? event});

final auditRepositoryProvider = Provider<AuditRepository>(
  (ref) => AuditRepositoryImpl(ref.watch(dioProvider)),
);

final auditEventsProvider = FutureProvider.autoDispose<List<AuditEventOption>>(
  (ref) => ref.watch(auditRepositoryProvider).events(),
);

/// The audit trail, newest first; the next page loads when the end is reached.
final auditListProvider = AsyncNotifierProvider.autoDispose
    .family<AuditListNotifier, PagedList<AuditEntry>, AuditFilter>(
      AuditListNotifier.new,
    );

class AuditListNotifier
    extends AutoDisposeFamilyAsyncNotifier<PagedList<AuditEntry>, AuditFilter>
    with PagedLoading<AuditEntry> {
  @override
  Future<PagedList<AuditEntry>> build(AuditFilter arg) => loadFirstPage();

  @override
  Future<Paginated<AuditEntry>> fetchPage(int page) => ref
      .read(auditRepositoryProvider)
      .list(query: arg.query, event: arg.event, page: page);
}
