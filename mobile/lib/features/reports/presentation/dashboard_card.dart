import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../domain/reports.dart';
import 'reports_controller.dart';
import '../../../core/l10n/locale_controller.dart';

/// Today's numbers for the store, shown at the top of the home page (Manager, Owner).
class DashboardCard extends ConsumerWidget {
  const DashboardCard({super.key, required this.storeId});
  final int storeId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final dashboard = ref.watch(dashboardProvider(storeId));
    return Card(
      margin: const EdgeInsets.all(16),
      child: InkWell(
        key: const Key('dashboard-card'),
        borderRadius: BorderRadius.circular(12),
        onTap: () => context.push('/reports'),
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: dashboard.when(
            loading: () => const LinearProgressIndicator(),
            error: (e, _) => Text(
              e is ApiException ? e.message : context.l10n.dashCannotLoadToday,
            ),
            data: (d) => _Body(d),
          ),
        ),
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body(this.d);
  final Dashboard d;

  @override
  Widget build(BuildContext context) {
    final t = d.today;
    final theme = Theme.of(context).textTheme;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(context.l10n.dashToday(d.date), style: theme.titleSmall),
        const SizedBox(height: 8),
        Text(
          formatVnd(t.revenueAfterReturns),
          key: const Key('dash-revenue'),
          style: theme.headlineMedium,
        ),
        Text(
          context.l10n.dashOrdersAvg(
            t.ordersCount,
            formatVnd(t.averageOrderValue),
          ),
          key: const Key('dash-orders'),
        ),
        if (t.returnsCount > 0)
          Text(
            context.l10n.dashSoldReturnedCap(
              formatVnd(t.revenue),
              formatVnd(t.returnsAmount),
            ),
            key: const Key('dash-returns'),
            style: theme.bodySmall,
          ),
        const SizedBox(height: 8),
        Wrap(
          spacing: 16,
          runSpacing: 4,
          children: [
            Text(
              context.l10n.dashGrossProfit(
                formatVnd(t.grossProfitAfterReturns),
              ),
            ),
            Text(
              context.l10n.dashStockValueLine(formatVnd(d.stock.valueAtCost)),
            ),
            if (d.stock.lowStockCount > 0)
              Text(
                context.l10n.dashLowStockCount(d.stock.lowStockCount),
                style: TextStyle(color: Colors.orange.shade800),
              ),
            if (d.openPurchaseOrders > 0)
              Text(context.l10n.dashDeliveriesWaiting(d.openPurchaseOrders)),
          ],
        ),
      ],
    );
  }
}
