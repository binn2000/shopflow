import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/stock.dart';
import 'inventory_controller.dart';
import '../../../core/l10n/locale_controller.dart';

/// Read-only stock of one store. Stock changes come from adjustments, sales,
/// purchases and transfers (server side).
class StockPage extends ConsumerStatefulWidget {
  const StockPage({super.key});

  @override
  ConsumerState<StockPage> createState() => _StockPageState();
}

class _StockPageState extends ConsumerState<StockPage> {
  final _search = TextEditingController();

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(stockControllerProvider);
    final controller = ref.read(stockControllerProvider.notifier);
    final stores = ref.watch(authControllerProvider).valueOrNull?.stores ?? [];
    final filter = state.valueOrNull?.filter;

    return Scaffold(
      appBar: AppBar(title: Text(context.l10n.navStock)),
      body: Column(
        children: [
          if (stores.length > 1 && filter != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
              child: DropdownButtonFormField<int>(
                key: const Key('stock-store'),
                initialValue: filter.storeId,
                decoration: InputDecoration(
                  labelText: context.l10n.commonStore,
                ),
                items: [
                  for (final s in stores)
                    DropdownMenuItem(value: s.id, child: Text(s.name)),
                ],
                onChanged: (id) => controller.setFilter(storeId: id),
              ),
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    key: const Key('stock-search'),
                    controller: _search,
                    decoration: InputDecoration(
                      prefixIcon: const Icon(Icons.search),
                      hintText: context.l10n.stockSearchHint,
                    ),
                    textInputAction: TextInputAction.search,
                    onSubmitted: (q) => controller.setFilter(query: q),
                  ),
                ),
                const SizedBox(width: 8),
                FilterChip(
                  label: Text(context.l10n.stockLowStock),
                  selected: filter?.lowOnly ?? false,
                  onSelected: (v) => controller.setFilter(lowOnly: v),
                ),
              ],
            ),
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: controller.refresh,
              child: state.when(
                skipLoadingOnRefresh: true,
                loading: () => const Center(child: CircularProgressIndicator()),
                error: (e, _) => StateMessage(
                  icon: Icons.error_outline,
                  text: e is ApiException
                      ? e.message
                      : context.l10n.commonSomethingWentWrong,
                  actionLabel: context.l10n.commonRetry,
                  onAction: controller.refresh,
                ),
                data: (list) {
                  if (list == null) {
                    return StateMessage(
                      icon: Icons.store_outlined,
                      text: context.l10n.posNotAssigned,
                    );
                  }
                  if (list.items.isEmpty) {
                    return StateMessage(
                      icon: Icons.inventory_2_outlined,
                      text: context.l10n.stockEmpty,
                    );
                  }
                  return NotificationListener<ScrollNotification>(
                    onNotification: (n) {
                      if (n.metrics.extentAfter < 300) controller.loadMore();
                      return false;
                    },
                    child: ListView.separated(
                      physics: const AlwaysScrollableScrollPhysics(),
                      itemCount: list.items.length,
                      separatorBuilder: (_, _) => const Divider(height: 1),
                      itemBuilder: (context, i) => _StockTile(
                        level: list.items[i],
                        onTap: () => context.push(
                          '/inventory/${list.filter.storeId}/ledger/${list.items[i].variantId}',
                          extra: list.items[i],
                        ),
                      ),
                    ),
                  );
                },
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _StockTile extends StatelessWidget {
  const _StockTile({required this.level, required this.onTap});
  final StockLevel level;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final color = level.quantity == 0
        ? scheme.error
        : (level.isLow ? Colors.orange.shade800 : null);
    return ListTile(
      title: Text(level.displayName),
      subtitle: Text(
        [
          level.sku,
          if (level.isLow) context.l10n.stockLowStock,
          if (!level.isActive) context.l10n.stockInactive,
        ].join(' · '),
      ),
      trailing: Text(
        '${level.quantity}',
        key: ValueKey('qty-${level.variantId}'),
        style: Theme.of(context).textTheme.titleLarge?.copyWith(color: color),
      ),
      onTap: onTap,
    );
  }
}
