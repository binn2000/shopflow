import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/state_message.dart';
import '../domain/export_record.dart';
import 'exports_controller.dart';
import '../../../core/l10n/locale_controller.dart';

String _size(int? bytes) {
  if (bytes == null) return '';
  if (bytes < 1024) return '$bytes B';
  if (bytes < 1024 * 1024) return '${(bytes / 1024).toStringAsFixed(1)} KB';
  return '${(bytes / 1024 / 1024).toStringAsFixed(1)} MB';
}

String _when(DateTime d) {
  String two(int v) => v.toString().padLeft(2, '0');
  return '${two(d.day)}/${two(d.month)} ${two(d.hour)}:${two(d.minute)}';
}

/// CSV exports the user asked for. They are prepared in the background: the
/// list refreshes when the "export ready" notification arrives, or on pull.
class ExportsPage extends ConsumerWidget {
  const ExportsPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final exports = ref.watch(exportsProvider);

    return Scaffold(
      appBar: AppBar(title: Text(context.l10n.navExports)),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(exportsProvider.future),
        child: exports.when(
          skipLoadingOnRefresh: true,
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (e, _) => StateMessage(
            icon: Icons.error_outline,
            text: e is ApiException
                ? e.message
                : context.l10n.commonSomethingWentWrong,
            actionLabel: context.l10n.commonRetry,
            onAction: () => ref.invalidate(exportsProvider),
          ),
          data: (items) => items.isEmpty
              ? StateMessage(
                  icon: Icons.download_outlined,
                  text: context.l10n.exportsEmpty,
                )
              : ListView.separated(
                  physics: const AlwaysScrollableScrollPhysics(),
                  itemCount: items.length,
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (context, i) {
                    final e = items[i];
                    return ListTile(
                      key: ValueKey('export-${e.id}'),
                      leading: Icon(switch (e.status) {
                        ExportStatus.ready => Icons.description_outlined,
                        ExportStatus.failed => Icons.error_outline,
                        _ => Icons.hourglass_empty,
                      }),
                      title: Text(
                        '${e.localizedType(context.l10n)} · ${e.storeName}',
                      ),
                      subtitle: Text(
                        [
                          e.status.localized(context.l10n),
                          if (e.from != null) '${e.from} – ${e.to}',
                          if (e.rows != null) context.l10n.exportsRows(e.rows!),
                          if (e.size != null) _size(e.size),
                          _when(e.createdAt),
                          ?e.error,
                        ].join(' · '),
                      ),
                      trailing: e.downloadable
                          ? const Icon(Icons.download)
                          : null,
                      onTap: e.downloadable
                          ? () => _open(context, ref, e)
                          : null,
                    );
                  },
                ),
        ),
      ),
    );
  }

  Future<void> _open(
    BuildContext context,
    WidgetRef ref,
    ExportRecord e,
  ) async {
    final messenger = ScaffoldMessenger.of(context);
    final l10n = context.l10n;
    try {
      final link = await ref.read(exportRepositoryProvider).link(e.id);
      final opened = await ref.read(exportOpenerProvider)(link.url);
      if (!opened) {
        messenger.showSnackBar(SnackBar(content: Text(l10n.exportsCannotOpen)));
      }
    } on ApiException catch (err) {
      messenger.showSnackBar(SnackBar(content: Text(err.message)));
      ref.invalidate(exportsProvider); // e.g. it just expired
    }
  }
}
