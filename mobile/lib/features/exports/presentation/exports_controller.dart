import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../../core/network/dio_client.dart';
import '../data/export_repository_impl.dart';
import '../domain/export_record.dart';
import '../domain/export_repository.dart';

final exportRepositoryProvider = Provider<ExportRepository>(
  (ref) => ExportRepositoryImpl(ref.watch(dioProvider)),
);

/// The user's own exports, newest first.
final exportsProvider = FutureProvider.autoDispose<List<ExportRecord>>(
  (ref) async => (await ref.watch(exportRepositoryProvider).list()).items,
);

/// Opens a download link in the system browser (replaceable in tests).
final exportOpenerProvider = Provider<Future<bool> Function(Uri url)>(
  (ref) =>
      (url) => launchUrl(url, mode: LaunchMode.externalApplication),
);
