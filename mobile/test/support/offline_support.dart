import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/features/offline/data/offline_store.dart';
import 'package:mobile/features/offline/presentation/offline_providers.dart';
import 'package:sembast/sembast_memory.dart';

var _n = 0;

/// A fresh in-memory offline database for one test (the real one needs the platform's file system / IndexedDB).
Override memoryOfflineStore([OfflineStore Function(Database db)? wrap]) =>
    offlineStoreProvider.overrideWith((ref) async {
      final db = await databaseFactoryMemory.openDatabase('test-${_n++}');
      return SembastOfflineStore(db);
    });
