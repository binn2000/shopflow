import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../../shared/widgets/paged_list_view.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/order.dart';
import 'orders_controller.dart';

/// Sales of one store, newest first; search by order code or customer.
class OrdersPage extends ConsumerStatefulWidget {
  const OrdersPage({super.key});

  @override
  ConsumerState<OrdersPage> createState() => _OrdersPageState();
}

class _OrdersPageState extends ConsumerState<OrdersPage> {
  final _search = TextEditingController();
  String _query = '';
  OrderStatus? _status;

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final stores = ref.watch(authControllerProvider).valueOrNull?.stores ?? [];
    final storeId = ref.watch(orderStoreProvider);

    if (storeId == null) {
      return Scaffold(
        appBar: AppBar(title: const Text('Orders')),
        body: const StateMessage(
          icon: Icons.store_outlined,
          text: 'You are not assigned to any store',
        ),
      );
    }
    final key = (storeId: storeId, query: _query, status: _status);
    final list = ref.watch(orderListProvider(key));

    return Scaffold(
      appBar: AppBar(title: const Text('Orders')),
      body: Column(
        children: [
          if (stores.length > 1)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
              child: DropdownButtonFormField<int>(
                key: const Key('order-store'),
                initialValue: storeId,
                decoration: const InputDecoration(labelText: 'Store'),
                items: [
                  for (final s in stores)
                    DropdownMenuItem(value: s.id, child: Text(s.name)),
                ],
                onChanged: (id) =>
                    ref.read(orderStoreProvider.notifier).state = id,
              ),
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
            child: TextField(
              key: const Key('order-search'),
              controller: _search,
              decoration: const InputDecoration(
                prefixIcon: Icon(Icons.search),
                hintText: 'Order code, customer name or phone',
              ),
              textInputAction: TextInputAction.search,
              onSubmitted: (v) => setState(() => _query = v.trim()),
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
            child: Wrap(
              spacing: 8,
              children: [
                for (final s in <OrderStatus?>[null, ...OrderStatus.values])
                  ChoiceChip(
                    label: Text(s?.label ?? 'All'),
                    selected: _status == s,
                    onSelected: (_) => setState(() => _status = s),
                  ),
              ],
            ),
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () => ref.refresh(orderListProvider(key).future),
              child: list.when(
                loading: () => const Center(child: CircularProgressIndicator()),
                error: (e, _) => StateMessage(
                  icon: Icons.error_outline,
                  text: e is ApiException ? e.message : 'Something went wrong',
                  actionLabel: 'Retry',
                  onAction: () => ref.invalidate(orderListProvider(key)),
                ),
                data: (orders) => orders.items.isEmpty
                    ? const StateMessage(
                        icon: Icons.receipt_long_outlined,
                        text: 'No orders',
                      )
                    : PagedListView<Order>(
                        list: orders,
                        onLoadMore: () => ref
                            .read(orderListProvider(key).notifier)
                            .loadMore(),
                        onRetry: () => ref
                            .read(orderListProvider(key).notifier)
                            .retryLoadMore(),
                        itemBuilder: (context, o) => ListTile(
                          key: ValueKey('order-${o.id}'),
                          title: Text(o.code),
                          subtitle: Text(
                            [
                              formatDateTime(o.createdAt),
                              o.customerName ?? 'Walk-in',
                              if (o.itemsCount != null) '${o.itemsCount} lines',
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
                          onTap: () => context.push('/orders/$storeId/${o.id}'),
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

class OrderStatusLabel extends StatelessWidget {
  const OrderStatusLabel(this.status, {super.key});
  final OrderStatus status;

  @override
  Widget build(BuildContext context) => Text(
    status.label,
    style: TextStyle(
      fontSize: 12,
      color: status == OrderStatus.cancelled
          ? Colors.grey.shade700
          : Colors.green.shade800,
    ),
  );
}

String formatDateTime(DateTime d) {
  String two(int v) => v.toString().padLeft(2, '0');
  return '${two(d.day)}/${two(d.month)} ${two(d.hour)}:${two(d.minute)}';
}
