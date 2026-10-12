import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../../shared/widgets/paged_list_view.dart';
import '../../../shared/widgets/state_message.dart';
import '../../orders/domain/order.dart';
import '../../orders/presentation/orders_page.dart'
    show OrderStatusLabel, formatDateTime;
import '../domain/customer_history.dart';
import 'customers_controller.dart';

/// What a customer bought: totals, then their orders, newest first. Tapping an order opens its receipt.
class CustomerHistoryPage extends ConsumerWidget {
  const CustomerHistoryPage({
    super.key,
    required this.customerId,
    this.customerName,
  });

  final int customerId;
  final String? customerName;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final list = ref.watch(customerOrdersProvider(customerId));
    final summary = ref.watch(customerSummaryProvider(customerId));

    return Scaffold(
      appBar: AppBar(title: Text(customerName ?? 'Purchase history')),
      body: Column(
        children: [
          summary.when(
            loading: () => const LinearProgressIndicator(),
            error: (_, _) => const SizedBox.shrink(),
            data: (s) => _SummaryCard(s),
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () {
                ref.invalidate(customerSummaryProvider(customerId));
                return ref.refresh(customerOrdersProvider(customerId).future);
              },
              child: list.when(
                loading: () => const Center(child: CircularProgressIndicator()),
                error: (e, _) => StateMessage(
                  icon: Icons.error_outline,
                  text: e is ApiException ? e.message : 'Something went wrong',
                  actionLabel: 'Retry',
                  onAction: () =>
                      ref.invalidate(customerOrdersProvider(customerId)),
                ),
                data: (orders) => orders.items.isEmpty
                    ? const StateMessage(
                        icon: Icons.receipt_long_outlined,
                        text: 'No purchases yet',
                      )
                    : PagedListView<Order>(
                        list: orders,
                        onLoadMore: () => ref
                            .read(customerOrdersProvider(customerId).notifier)
                            .loadMore(),
                        onRetry: () => ref
                            .read(customerOrdersProvider(customerId).notifier)
                            .retryLoadMore(),
                        itemBuilder: (context, o) => ListTile(
                          key: ValueKey('history-${o.id}'),
                          title: Text(o.code),
                          subtitle: Text(
                            [
                              formatDateTime(o.createdAt),
                              o.storeName,
                              if (o.itemsCount != null) '${o.itemsCount} lines',
                              if (o.returnedTotal > 0)
                                'returned ${formatVnd(o.returnedTotal)}',
                            ].join(' · '),
                          ),
                          trailing: Column(
                            mainAxisAlignment: MainAxisAlignment.center,
                            crossAxisAlignment: CrossAxisAlignment.end,
                            children: [
                              Text(formatVnd(o.total)),
                              OrderStatusLabel(o.status),
                            ],
                          ),
                          onTap: () =>
                              context.push('/orders/${o.storeId}/${o.id}'),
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

class _SummaryCard extends StatelessWidget {
  const _SummaryCard(this.s);
  final CustomerSummary s;

  @override
  Widget build(BuildContext context) {
    Widget stat(String label, String value, Key key) => Expanded(
      child: Column(
        children: [
          Text(value, key: key, style: Theme.of(context).textTheme.titleMedium),
          Text(label, style: Theme.of(context).textTheme.bodySmall),
        ],
      ),
    );
    return Card(
      margin: const EdgeInsets.fromLTRB(16, 8, 16, 8),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          children: [
            Row(
              children: [
                stat('Spent', formatVnd(s.totalSpent), const Key('hist-spent')),
                stat('Orders', '${s.ordersCount}', const Key('hist-orders')),
                stat(
                  'Average',
                  formatVnd(s.averageOrderValue),
                  const Key('hist-average'),
                ),
              ],
            ),
            if (s.lastOrderAt != null || s.returnedTotal > 0)
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Text(
                  [
                    if (s.lastOrderAt != null)
                      'Last purchase ${formatDateTime(s.lastOrderAt!)}',
                    if (s.returnedTotal > 0)
                      'Returned ${formatVnd(s.returnedTotal)}',
                    if (s.cancelledCount > 0) '${s.cancelledCount} cancelled',
                  ].join(' · '),
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              ),
          ],
        ),
      ),
    );
  }
}
