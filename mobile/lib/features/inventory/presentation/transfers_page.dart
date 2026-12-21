import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/stock_transfer.dart';
import 'transfers_controller.dart';
import '../../../core/l10n/locale_controller.dart';

class TransfersPage extends ConsumerStatefulWidget {
  const TransfersPage({super.key});

  @override
  ConsumerState<TransfersPage> createState() => _TransfersPageState();
}

class _TransfersPageState extends ConsumerState<TransfersPage> {
  TransferDirection _direction = TransferDirection.incoming;

  @override
  Widget build(BuildContext context) {
    final user = ref.watch(authControllerProvider).valueOrNull;
    final stores = user?.stores ?? [];
    final storeId = ref.watch(transferStoreProvider);
    final canAdjust = user?.can('inventory.adjust') ?? false;

    if (storeId == null) {
      return Scaffold(
        appBar: AppBar(title: Text(context.l10n.navTransfers)),
        body: StateMessage(
          icon: Icons.store_outlined,
          text: context.l10n.posNotAssigned,
        ),
      );
    }
    final key = (storeId: storeId, direction: _direction);
    final list = ref.watch(transferListProvider(key));

    return Scaffold(
      appBar: AppBar(title: Text(context.l10n.navTransfers)),
      floatingActionButton: canAdjust
          ? FloatingActionButton.extended(
              icon: const Icon(Icons.local_shipping_outlined),
              label: Text(context.l10n.transfersSendStock),
              onPressed: () => context.push('/transfers/$storeId/new'),
            )
          : null,
      body: Column(
        children: [
          if (stores.length > 1)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
              child: DropdownButtonFormField<int>(
                key: const Key('transfer-store'),
                initialValue: storeId,
                decoration: InputDecoration(
                  labelText: context.l10n.commonStore,
                ),
                items: [
                  for (final s in stores)
                    DropdownMenuItem(value: s.id, child: Text(s.name)),
                ],
                onChanged: (id) =>
                    ref.read(transferStoreProvider.notifier).state = id,
              ),
            ),
          Padding(
            padding: const EdgeInsets.all(12),
            child: SegmentedButton<TransferDirection>(
              segments: [
                ButtonSegment(
                  value: TransferDirection.incoming,
                  label: Text(context.l10n.transfersIncoming),
                ),
                ButtonSegment(
                  value: TransferDirection.outgoing,
                  label: Text(context.l10n.transfersOutgoing),
                ),
              ],
              selected: {_direction},
              onSelectionChanged: (s) => setState(() => _direction = s.first),
            ),
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () => ref.refresh(transferListProvider(key).future),
              child: list.when(
                loading: () => const Center(child: CircularProgressIndicator()),
                error: (e, _) => StateMessage(
                  icon: Icons.error_outline,
                  text: e is ApiException
                      ? e.message
                      : context.l10n.commonSomethingWentWrong,
                  actionLabel: context.l10n.commonRetry,
                  onAction: () => ref.invalidate(transferListProvider(key)),
                ),
                data: (items) => items.isEmpty
                    ? StateMessage(
                        icon: Icons.local_shipping_outlined,
                        text: context.l10n.transfersEmpty,
                      )
                    : ListView.separated(
                        physics: const AlwaysScrollableScrollPhysics(),
                        itemCount: items.length,
                        separatorBuilder: (_, _) => const Divider(height: 1),
                        itemBuilder: (context, i) {
                          final t = items[i];
                          return ListTile(
                            title: Text(t.code),
                            subtitle: Text(
                              context.l10n.transfersRoute(
                                t.from.name,
                                t.to.name,
                                t.itemsCount,
                              ),
                            ),
                            trailing: TransferStatusChip(t.status),
                            onTap: () =>
                                context.push('/transfers/$storeId/${t.id}'),
                          );
                        },
                      ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class TransferStatusChip extends StatelessWidget {
  const TransferStatusChip(this.status, {super.key});
  final TransferStatus status;

  @override
  Widget build(BuildContext context) {
    final color = switch (status) {
      TransferStatus.inTransit => Colors.orange,
      TransferStatus.received => Colors.green,
      TransferStatus.cancelled => Colors.grey,
    };
    return Chip(
      label: Text(status.localized(context.l10n)),
      side: BorderSide(color: color),
      labelStyle: TextStyle(color: color.shade800),
      visualDensity: VisualDensity.compact,
    );
  }
}
