import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../../shared/widgets/paged_list_view.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/purchase_order.dart';
import 'purchasing_controller.dart';
import '../../../core/l10n/locale_controller.dart';

/// Purchase orders of the receiving store; "Waiting" = ordered / partially
/// received (what the warehouse expects to receive).
class PurchaseOrdersPage extends ConsumerStatefulWidget {
  const PurchaseOrdersPage({super.key});

  @override
  ConsumerState<PurchaseOrdersPage> createState() => _PurchaseOrdersPageState();
}

class _PurchaseOrdersPageState extends ConsumerState<PurchaseOrdersPage> {
  bool _open = true;

  @override
  Widget build(BuildContext context) {
    final user = ref.watch(authControllerProvider).valueOrNull;
    final stores = user?.stores ?? [];
    final storeId = ref.watch(purchaseStoreProvider);
    final canCreate = user?.can('purchases.create') ?? false;

    if (storeId == null) {
      return Scaffold(
        appBar: AppBar(title: Text(context.l10n.navPurchaseOrders)),
        body: StateMessage(
          icon: Icons.store_outlined,
          text: context.l10n.posNotAssigned,
        ),
      );
    }
    final key = (storeId: storeId, open: _open);
    final list = ref.watch(purchaseOrderListProvider(key));

    return Scaffold(
      appBar: AppBar(title: Text(context.l10n.navPurchaseOrders)),
      floatingActionButton: canCreate
          ? FloatingActionButton.extended(
              key: const Key('po-new'),
              icon: const Icon(Icons.add),
              label: Text(context.l10n.poNew),
              onPressed: () => context.push('/purchase-orders/$storeId/new'),
            )
          : null,
      body: Column(
        children: [
          if (stores.length > 1)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
              child: DropdownButtonFormField<int>(
                key: const Key('po-store'),
                initialValue: storeId,
                decoration: InputDecoration(
                  labelText: context.l10n.poReceivingStore,
                ),
                items: [
                  for (final s in stores)
                    DropdownMenuItem(value: s.id, child: Text(s.name)),
                ],
                onChanged: (id) =>
                    ref.read(purchaseStoreProvider.notifier).state = id,
              ),
            ),
          Padding(
            padding: const EdgeInsets.all(12),
            child: SegmentedButton<bool>(
              segments: [
                ButtonSegment(value: true, label: Text(context.l10n.poWaiting)),
                ButtonSegment(
                  value: false,
                  label: Text(context.l10n.commonAll),
                ),
              ],
              selected: {_open},
              onSelectionChanged: (s) => setState(() => _open = s.first),
            ),
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () =>
                  ref.refresh(purchaseOrderListProvider(key).future),
              child: list.when(
                loading: () => const Center(child: CircularProgressIndicator()),
                error: (e, _) => StateMessage(
                  icon: Icons.error_outline,
                  text: e is ApiException
                      ? e.message
                      : context.l10n.commonSomethingWentWrong,
                  actionLabel: context.l10n.commonRetry,
                  onAction: () =>
                      ref.invalidate(purchaseOrderListProvider(key)),
                ),
                data: (orders) => orders.items.isEmpty
                    ? StateMessage(
                        icon: Icons.inventory_2_outlined,
                        text: _open
                            ? context.l10n.poNoDeliveries
                            : context.l10n.poNoOrders,
                      )
                    : PagedListView<PurchaseOrder>(
                        list: orders,
                        onLoadMore: () => ref
                            .read(purchaseOrderListProvider(key).notifier)
                            .loadMore(),
                        onRetry: () => ref
                            .read(purchaseOrderListProvider(key).notifier)
                            .retryLoadMore(),
                        itemBuilder: (context, o) => ListTile(
                          key: ValueKey('po-${o.id}'),
                          title: Text('${o.code} · ${o.supplierName}'),
                          subtitle: Text(
                            [
                              if (o.expectedAt != null)
                                context.l10n.poExpected(o.expectedAt!),
                              if (o.itemsCount != null)
                                context.l10n.ordersLines(o.itemsCount!),
                              formatVnd(o.total),
                            ].join(' · '),
                          ),
                          trailing: PurchaseStatusChip(o.status),
                          onTap: () =>
                              context.push('/purchase-orders/$storeId/${o.id}'),
                        ),
                      ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class PurchaseStatusChip extends StatelessWidget {
  const PurchaseStatusChip(this.status, {super.key});
  final PurchaseOrderStatus status;

  @override
  Widget build(BuildContext context) {
    final color = switch (status) {
      PurchaseOrderStatus.draft => Colors.blueGrey,
      PurchaseOrderStatus.ordered => Colors.blue,
      PurchaseOrderStatus.partiallyReceived => Colors.orange,
      PurchaseOrderStatus.received => Colors.green,
      PurchaseOrderStatus.cancelled ||
      PurchaseOrderStatus.closed => Colors.grey,
    };
    return Chip(
      label: Text(status.localized(context.l10n)),
      side: BorderSide(color: color),
      labelStyle: TextStyle(color: color.shade800),
      visualDensity: VisualDensity.compact,
    );
  }
}
