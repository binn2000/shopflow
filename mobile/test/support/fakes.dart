import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/exports/domain/export_record.dart';
import 'package:mobile/features/exports/domain/export_repository.dart';
import 'package:mobile/features/notifications/domain/app_notification.dart';
import 'package:mobile/features/notifications/domain/notification_repository.dart';
import 'package:mobile/features/realtime/data/realtime_repository.dart';
import 'package:mobile/features/realtime/domain/realtime_config.dart';

AppNotification notification(
  String id, {
  String kind = 'low_stock',
  String title = 'Low stock: Coke',
  bool read = false,
  Map<String, dynamic> data = const {'store_id': 1, 'product_variant_id': 3},
}) => AppNotification(
  id: id,
  kind: kind,
  title: title,
  body: 'Coke is down to 9 at Main.',
  data: data,
  createdAt: DateTime(2026, 10, 8, 9, 30),
  readAt: read ? DateTime(2026, 10, 8, 9, 31) : null,
);

class FakeNotificationRepository implements NotificationRepository {
  FakeNotificationRepository([List<AppNotification>? items])
    : items = items ?? [];
  List<AppNotification> items;
  final List<String> markedRead = [];
  int markAllCalls = 0;
  int unreadCalls = 0;

  @override
  Future<Paginated<AppNotification>> list({int page = 1}) async => Paginated(
    items: List.of(items),
    currentPage: 1,
    perPage: 50,
    total: items.length,
    lastPage: 1,
  );

  @override
  Future<int> unreadCount() async {
    unreadCalls++;
    return items.where((n) => !n.isRead).length;
  }

  @override
  Future<AppNotification> markRead(String id) async {
    markedRead.add(id);
    final updated = items.firstWhere((n) => n.id == id).markedRead();
    items = [for (final n in items) n.id == id ? updated : n];
    return updated;
  }

  @override
  Future<void> markAllRead() async {
    markAllCalls++;
    items = [for (final n in items) n.markedRead()];
  }
}

/// Realtime switched off: nothing is requested from the network in tests.
class FakeRealtimeRepository implements RealtimeRepository {
  FakeRealtimeRepository({
    this.value = const RealtimeConfig(enabled: false),
    this.fail = false,
  });
  RealtimeConfig value;
  bool fail;
  final List<(String, String)> authorized = [];

  @override
  Future<RealtimeConfig> config() async {
    if (fail) throw const ApiException(message: 'down');
    return value;
  }

  @override
  Future<String> authorize(String socketId, String channel) async {
    authorized.add((socketId, channel));
    return 'key:sig-$channel';
  }
}

ExportRecord exportRecord(
  int id, {
  String type = 'Stock',
  ExportStatus status = ExportStatus.ready,
  bool downloadable = true,
  String? error,
}) => ExportRecord(
  id: id,
  typeLabel: type,
  status: status,
  storeName: 'Main',
  createdAt: DateTime(2026, 10, 8, 9, 30),
  downloadable: downloadable,
  fileName: 'stock-MAIN-2026-10-08.csv',
  rows: status == ExportStatus.ready ? 12 : null,
  size: status == ExportStatus.ready ? 2048 : null,
  error: error,
);

class FakeExportRepository implements ExportRepository {
  FakeExportRepository([List<ExportRecord>? items]) : items = items ?? [];
  List<ExportRecord> items;
  final List<(int, ExportKind, DateTime?, DateTime?)> requests = [];
  final List<int> linkRequests = [];
  ApiException? linkError;
  ApiException? requestError;

  @override
  Future<ExportRecord> request(
    int storeId,
    ExportKind kind, {
    DateTime? from,
    DateTime? to,
  }) async {
    if (requestError != null) throw requestError!;
    requests.add((storeId, kind, from, to));
    final record = exportRecord(
      100 + requests.length,
      type: kind.label,
      status: ExportStatus.pending,
      downloadable: false,
    );
    items = [record, ...items];
    return record;
  }

  @override
  Future<Paginated<ExportRecord>> list() async => Paginated(
    items: List.of(items),
    currentPage: 1,
    perPage: 50,
    total: items.length,
    lastPage: 1,
  );

  @override
  Future<ExportLink> link(int id) async {
    linkRequests.add(id);
    if (linkError != null) throw linkError!;
    return ExportLink(
      url: Uri.parse(
        'http://127.0.0.1:8010/api/v1/exports/$id/download?signature=abc',
      ),
      fileName: 'stock.csv',
    );
  }
}
