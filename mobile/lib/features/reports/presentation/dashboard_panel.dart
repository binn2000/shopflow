import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../domain/reports.dart';
import 'reports_controller.dart';

/// The wide-screen home: today's numbers, the last seven days, best sellers and what needs attention
/// (TASK-037). Same data as the phone's [DashboardCard], laid out for a big screen.
class DashboardPanel extends ConsumerWidget {
  const DashboardPanel({super.key, required this.storeId});
  final int storeId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final dashboard = ref.watch(dashboardProvider(storeId));
    return dashboard.when(
      loading: () => const Padding(
        padding: EdgeInsets.all(48),
        child: Center(child: CircularProgressIndicator()),
      ),
      error: (e, _) => Padding(
        padding: const EdgeInsets.all(24),
        child: Row(
          children: [
            Expanded(
              child: Text(
                e is ApiException ? e.message : 'Cannot load the dashboard',
              ),
            ),
            TextButton(
              onPressed: () => ref.invalidate(dashboardProvider(storeId)),
              child: const Text('Retry'),
            ),
          ],
        ),
      ),
      data: (d) => _Content(d),
    );
  }
}

class _Content extends StatelessWidget {
  const _Content(this.d);
  final Dashboard d;

  @override
  Widget build(BuildContext context) {
    final t = d.today;
    return Column(
      key: const Key('dashboard-panel'),
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          'Today · ${d.date}',
          style: Theme.of(context).textTheme.titleMedium,
        ),
        const SizedBox(height: 12),
        Wrap(
          spacing: 12,
          runSpacing: 12,
          children: [
            _Kpi(
              'Revenue',
              formatVnd(t.revenueAfterReturns),
              note: t.returnsCount > 0
                  ? 'sold ${formatVnd(t.revenue)} · returned ${formatVnd(t.returnsAmount)}'
                  : null,
              key: const Key('kpi-revenue'),
            ),
            _Kpi(
              'Orders',
              '${t.ordersCount}',
              note: 'avg ${formatVnd(t.averageOrderValue)}',
              key: const Key('kpi-orders'),
            ),
            _Kpi(
              'Gross profit',
              formatVnd(t.grossProfitAfterReturns),
              key: const Key('kpi-profit'),
            ),
            _Kpi(
              'Stock value',
              formatVnd(d.stock.valueAtCost),
              key: const Key('kpi-stock'),
            ),
          ],
        ),
        const SizedBox(height: 16),
        LayoutBuilder(
          builder: (context, c) {
            final week = _Card(title: 'Last 7 days', child: _Bars(d.last7Days));
            final best = _Card(
              title: 'Best sellers today',
              child: _BestSellers(d.topProductsToday),
            );
            final attention = _Card(
              title: 'Needs attention',
              child: _Attention(d),
            );
            if (c.maxWidth < 760) {
              return Column(children: [week, best, attention]);
            }
            return Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(flex: 3, child: week),
                const SizedBox(width: 12),
                Expanded(flex: 2, child: Column(children: [best, attention])),
              ],
            );
          },
        ),
      ],
    );
  }
}

class _Kpi extends StatelessWidget {
  const _Kpi(this.label, this.value, {this.note, super.key});
  final String label;
  final String value;
  final String? note;

  @override
  Widget build(BuildContext context) => SizedBox(
    width: 240,
    child: Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(label, style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: 4),
            Text(value, style: Theme.of(context).textTheme.headlineSmall),
            if (note != null)
              Text(note!, style: Theme.of(context).textTheme.bodySmall),
          ],
        ),
      ),
    ),
  );
}

class _Card extends StatelessWidget {
  const _Card({required this.title, required this.child});
  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) => SizedBox(
    width: double.infinity,
    child: Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title, style: Theme.of(context).textTheme.titleSmall),
            const SizedBox(height: 12),
            child,
          ],
        ),
      ),
    ),
  );
}

/// One bar per day; the tallest day fills the height.
class _Bars extends StatelessWidget {
  const _Bars(this.days);
  final List<DayTotal> days;

  @override
  Widget build(BuildContext context) {
    final max = days.fold(
      0,
      (m, d) => d.revenueAfterReturns > m ? d.revenueAfterReturns : m,
    );
    final color = Theme.of(context).colorScheme.primary;
    return SizedBox(
      height: 160,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          for (final d in days)
            Expanded(
              child: Tooltip(
                message:
                    '${d.date}: ${formatVnd(d.revenueAfterReturns)} · ${d.ordersCount} orders',
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.end,
                  children: [
                    Flexible(
                      child: FractionallySizedBox(
                        heightFactor: max == 0
                            ? 0.02
                            : (d.revenueAfterReturns / max).clamp(0.02, 1),
                        child: Container(
                          key: Key('bar-${d.date}'),
                          margin: const EdgeInsets.symmetric(horizontal: 6),
                          decoration: BoxDecoration(
                            color: color,
                            borderRadius: BorderRadius.circular(4),
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      d.date.substring(8),
                      style: Theme.of(context).textTheme.labelSmall,
                    ),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class _BestSellers extends StatelessWidget {
  const _BestSellers(this.products);
  final List<ProductTotal> products;

  @override
  Widget build(BuildContext context) {
    if (products.isEmpty) return const Text('No sales yet today');
    return Column(
      children: [
        for (final p in products)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 4),
            child: Row(
              children: [
                Expanded(child: Text(p.name, overflow: TextOverflow.ellipsis)),
                Text('${p.quantity} × '),
                Text(formatVnd(p.revenue)),
              ],
            ),
          ),
      ],
    );
  }
}

class _Attention extends StatelessWidget {
  const _Attention(this.d);
  final Dashboard d;

  @override
  Widget build(BuildContext context) {
    Widget row(IconData icon, String text, String path, {Color? color}) =>
        ListTile(
          dense: true,
          contentPadding: EdgeInsets.zero,
          leading: Icon(icon, color: color),
          title: Text(text),
          trailing: const Icon(Icons.chevron_right),
          onTap: () => GoRouter.maybeOf(context)?.go(path),
        );

    final items = <Widget>[
      if (d.stock.lowStockCount > 0)
        row(
          Icons.warning_amber_outlined,
          '${d.stock.lowStockCount} products low on stock',
          '/reports',
          color: Colors.orange.shade800,
        ),
      if (d.stock.outOfStockCount > 0)
        row(
          Icons.remove_shopping_cart_outlined,
          '${d.stock.outOfStockCount} products out of stock',
          '/inventory',
          color: Colors.red.shade700,
        ),
      if (d.openPurchaseOrders > 0)
        row(
          Icons.local_shipping_outlined,
          '${d.openPurchaseOrders} deliveries waiting',
          '/purchase-orders',
        ),
      if (d.today.cancelledCount > 0)
        row(
          Icons.cancel_outlined,
          '${d.today.cancelledCount} orders cancelled today',
          '/orders',
        ),
    ];
    return items.isEmpty
        ? const Text('Nothing needs attention')
        : Column(children: items);
  }
}
