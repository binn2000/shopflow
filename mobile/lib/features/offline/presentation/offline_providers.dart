import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../data/database_opener.dart';
import '../data/offline_store.dart';
import '../data/offline_sync.dart';

/// The device's local database (tests override this with an in-memory one).
final offlineStoreProvider = FutureProvider<OfflineStore>((ref) async {
  final db = await openOfflineDatabase();
  ref.onDispose(db.close);
  return SembastOfflineStore(db);
});

final offlineSyncProvider = FutureProvider<OfflineSync>(
  (ref) async => OfflineSync(
    ref.watch(dioProvider),
    await ref.watch(offlineStoreProvider.future),
  ),
);
