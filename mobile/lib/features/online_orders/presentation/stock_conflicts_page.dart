import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/l10n/locale_controller.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/network/dio_client.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../../orders/presentation/orders_controller.dart';
import '../data/stock_conflict_repository.dart';
import '../domain/stock_conflict.dart';

final stockConflictRepositoryProvider = Provider<StockConflictRepository>(
  (ref) => StockConflictRepository(ref.watch(dioProvider)),
);

final stockConflictsProvider = FutureProvider.autoDispose
    .family<List<StockConflict>, int>(
      (ref, storeId) =>
          ref.watch(stockConflictRepositoryProvider).open(storeId),
    );

/// Reconciliation after offline sales: what is still short, and closing it once the shelf covers it.
class StockConflictsPage extends ConsumerWidget {
  const StockConflictsPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = context.l10n;
    final stores = ref.watch(authControllerProvider).valueOrNull?.stores ?? [];
    final storeId = ref.watch(orderStoreProvider);
    final appBar = AppBar(title: Text(l.navStockConflicts));

    if (storeId == null) {
      return Scaffold(
        appBar: appBar,
        body: StateMessage(icon: Icons.store_outlined, text: l.posNotAssigned),
      );
    }
    final list = ref.watch(stockConflictsProvider(storeId));

    return Scaffold(
      appBar: appBar,
      body: Column(
        children: [
          if (stores.length > 1)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
              child: DropdownButtonFormField<int>(
                initialValue: storeId,
                decoration: InputDecoration(labelText: l.commonStore),
                items: [
                  for (final s in stores)
                    DropdownMenuItem(value: s.id, child: Text(s.name)),
                ],
                onChanged: (id) =>
                    ref.read(orderStoreProvider.notifier).state = id,
              ),
            ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () =>
                  ref.refresh(stockConflictsProvider(storeId).future),
              child: list.when(
                loading: () => const Center(child: CircularProgressIndicator()),
                error: (e, _) => StateMessage(
                  icon: Icons.error_outline,
                  text: e is ApiException
                      ? e.message
                      : l.commonSomethingWentWrong,
                  actionLabel: l.commonRetry,
                  onAction: () =>
                      ref.invalidate(stockConflictsProvider(storeId)),
                ),
                data: (conflicts) => conflicts.isEmpty
                    ? StateMessage(icon: Icons.rule, text: l.conflictsEmpty)
                    : ListView(
                        children: [
                          for (final c in conflicts)
                            ListTile(
                              title: Text('${c.name} (${c.sku})'),
                              subtitle: Text(
                                [
                                  switch (c.type) {
                                    'offline_oversold' => l.conflictOversold,
                                    'offline_took_held' => l.conflictTookHeld,
                                    _ => l.conflictLatePayment,
                                  },
                                  ?c.orderCode,
                                  ?c.onlineOrderCode,
                                  l.conflictShortNow(c.shortageNow),
                                ].join(' · '),
                              ),
                              trailing: TextButton(
                                key: Key('conflict-resolve-${c.id}'),
                                onPressed: () =>
                                    _resolve(context, ref, storeId, c),
                                child: Text(l.conflictResolve),
                              ),
                            ),
                        ],
                      ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _resolve(
    BuildContext context,
    WidgetRef ref,
    int storeId,
    StockConflict conflict,
  ) async {
    final messenger = ScaffoldMessenger.of(context);
    var note = '';
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: Text(dialog.l10n.conflictResolve),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(dialog.l10n.conflictResolveHint),
            TextField(
              key: const Key('conflict-note'),
              decoration: InputDecoration(labelText: dialog.l10n.conflictNote),
              maxLength: 500,
              onChanged: (v) => note = v.trim(),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: Text(MaterialLocalizations.of(dialog).cancelButtonLabel),
          ),
          FilledButton(
            key: const Key('conflict-ok'),
            onPressed: () {
              if (note.isNotEmpty) Navigator.pop(dialog, true);
            },
            child: Text(MaterialLocalizations.of(dialog).okButtonLabel),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await ref
          .read(stockConflictRepositoryProvider)
          .resolve(storeId, conflict.id, note);
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
    ref.invalidate(stockConflictsProvider(storeId));
  }
}
