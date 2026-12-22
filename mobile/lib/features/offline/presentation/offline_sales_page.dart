import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../../core/l10n/locale_controller.dart';
import '../../../core/utils/money.dart';
import '../domain/pending_sale.dart';
import 'offline_controller.dart';

/// Sales still on this device: the ones waiting to sync and the ones the server refused (ADR-035).
class OfflineSalesPage extends ConsumerWidget {
  const OfflineSalesPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final state = ref.watch(offlineControllerProvider);
    final notifier = ref.read(offlineControllerProvider.notifier);
    final time = DateFormat.yMd(l10n.localeName).add_Hm();

    Widget tile(PendingSale s) => ListTile(
      key: Key('offline-sale-${s.saleKey}'),
      title: Text('${s.provisionalCode} · ${formatVnd(s.total)}'),
      subtitle: Text(
        [
          l10n.offlineSoldAt(time.format(s.soldAt)),
          if (s.error != null) s.error!,
        ].join('\n'),
      ),
      isThreeLine: s.error != null,
      trailing: s.status == PendingStatus.failed
          ? Wrap(
              children: [
                TextButton(
                  onPressed: () => notifier.retry(s.saleKey),
                  child: Text(l10n.offlineRetry),
                ),
                TextButton(
                  onPressed: () async {
                    final ok = await showDialog<bool>(
                      context: context,
                      builder: (_) => AlertDialog(
                        title: Text(l10n.offlineDiscardTitle),
                        content: Text(l10n.offlineDiscardBody),
                        actions: [
                          TextButton(
                            onPressed: () => Navigator.pop(context, false),
                            child: Text(l10n.commonBack),
                          ),
                          FilledButton(
                            onPressed: () => Navigator.pop(context, true),
                            child: Text(l10n.offlineDiscard),
                          ),
                        ],
                      ),
                    );
                    if (ok == true) await notifier.discard(s.saleKey);
                  },
                  child: Text(l10n.offlineDiscard),
                ),
              ],
            )
          : null,
    );

    return Scaffold(
      appBar: AppBar(
        title: Text(l10n.offlinePageTitle),
        actions: [
          IconButton(
            tooltip: l10n.offlineSyncNow,
            onPressed: state.syncing ? null : notifier.sync,
            icon: const Icon(Icons.sync),
          ),
        ],
      ),
      body: ListView(
        children: [
          ListTile(
            leading: const Icon(Icons.inventory_2_outlined),
            title: Text(l10n.offlineCatalogSize(state.catalogSize)),
          ),
          if (state.sales.isEmpty)
            Padding(
              padding: const EdgeInsets.all(24),
              child: Text(l10n.offlineEmpty, textAlign: TextAlign.center),
            ),
          if (state.failed.isNotEmpty) ...[
            _Header(l10n.offlineRefusedTitle),
            for (final s in state.failed) tile(s),
          ],
          if (state.waiting.isNotEmpty) ...[
            _Header(l10n.offlineWaitingTitle),
            for (final s in state.waiting) tile(s),
          ],
        ],
      ),
    );
  }
}

class _Header extends StatelessWidget {
  const _Header(this.text);
  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(16, 16, 16, 4),
    child: Text(text, style: Theme.of(context).textTheme.titleSmall),
  );
}
