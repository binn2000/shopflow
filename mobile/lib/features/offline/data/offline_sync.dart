import 'package:dio/dio.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/network/api_request.dart';
import '../domain/pending_sale.dart';
import 'offline_store.dart';

/// Outcome of one pass over the queue.
class SyncReport {
  const SyncReport({
    this.sent = 0,
    this.rejected = 0,
    this.unreachable = false,
  });

  /// Sales the server accepted (they leave the queue).
  final int sent;

  /// Sales the server refused for good (they stay, marked failed, for a person to look at).
  final int rejected;

  /// The pass stopped because the server could not be reached (or the session ended); the rest stays queued.
  final bool unreachable;
}

/// Sends the queue and refreshes the catalog (ADR-035). Sales go oldest first, one at a time, each under its own
/// Idempotency-Key — resending a sale that already arrived returns the same order, never a second one.
class OfflineSync {
  const OfflineSync(this._dio, this._store);
  final Dio _dio;
  final OfflineStore _store;

  static const _catalogPageSize = 200;

  /// Sales of [userId] only: the server records the signed-in user as the cashier.
  Future<SyncReport> syncQueue(int userId) async {
    var sent = 0;
    var rejected = 0;
    final queue = (await _store.sales()).where(
      (s) => s.userId == userId && s.status == PendingStatus.pending,
    );
    for (final sale in queue) {
      try {
        await apiRequest<Map<String, dynamic>>(
          () => _dio.post<dynamic>(
            '/stores/${sale.storeId}/orders',
            // The till's clock now: lets the server tell a wrong clock from a sale that simply waited.
            data: {
              ...sale.body,
              'sent_at': DateTime.now().toUtc().toIso8601String(),
            },
            options: Options(headers: {'Idempotency-Key': sale.saleKey}),
          ),
        );
        await _store.removeSale(sale.saleKey);
        sent++;
      } on ApiException catch (e) {
        if (_isTransient(e)) {
          await _store.updateSale(sale.copyWith(attempts: sale.attempts + 1));
          return SyncReport(sent: sent, rejected: rejected, unreachable: true);
        }
        await _store.updateSale(
          sale.copyWith(
            status: PendingStatus.failed,
            error: _reason(e),
            attempts: sale.attempts + 1,
          ),
        );
        rejected++;
      }
    }
    return SyncReport(sent: sent, rejected: rejected);
  }

  /// Downloads every sellable variant and replaces the local copy. Returns how many were stored.
  Future<int> refreshCatalog() async {
    final all = <Map<String, dynamic>>[];
    var page = 1;
    int last;
    do {
      final data = await apiRequest<Map<String, dynamic>>(
        () => _dio.get<dynamic>(
          '/pos/catalog',
          queryParameters: {'page': page, 'per_page': _catalogPageSize},
        ),
      );
      all.addAll((data['items'] as List<dynamic>).cast<Map<String, dynamic>>());
      last = (data['meta'] as Map<String, dynamic>)['last_page'] as int;
      page++;
    } while (page <= last);
    await _store.replaceCatalog(all);
    await _store.putSetting('catalog', {
      'synced_at': DateTime.now().toUtc().toIso8601String(),
      'count': all.length,
    });
    return all.length;
  }

  /// Downloads the active customers for picking at the till while offline.
  Future<void> refreshCustomers() async {
    final all = <Map<String, dynamic>>[];
    var page = 1;
    int last;
    do {
      final data = await apiRequest<Map<String, dynamic>>(
        () => _dio.get<dynamic>(
          '/customers',
          queryParameters: {'page': page, 'per_page': 100, 'is_active': 1},
        ),
      );
      all.addAll((data['items'] as List<dynamic>).cast<Map<String, dynamic>>());
      last = (data['meta'] as Map<String, dynamic>)['last_page'] as int;
      page++;
    } while (page <= last);
    await _store.replaceCustomers(all);
  }

  /// No answer from the server, a server-side hiccup, throttling, or a lost session: try again later.
  static bool _isTransient(ApiException e) {
    final code = e.statusCode;
    return code == null ||
        code >= 500 ||
        code == 401 ||
        code == 408 ||
        code == 429;
  }

  static String _reason(ApiException e) {
    final first = e.errors.values
        .whereType<List<dynamic>>()
        .expand((l) => l)
        .whereType<String>()
        .firstOrNull;
    return first ?? e.message;
  }
}
