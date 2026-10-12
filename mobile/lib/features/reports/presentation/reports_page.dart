import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../../exports/domain/export_record.dart';
import '../../exports/presentation/exports_controller.dart';
import '../domain/reports.dart';
import 'reports_controller.dart';

enum _Tab { sales, purchases, stock }

/// Sales, purchases and stock of one store. Sales and purchases cover a chosen
/// range of local days (default: the last 7 days); stock is the current state.
class ReportsPage extends ConsumerStatefulWidget {
  const ReportsPage({super.key});

  @override
  ConsumerState<ReportsPage> createState() => _ReportsPageState();
}

class _ReportsPageState extends ConsumerState<ReportsPage> {
  _Tab _tab = _Tab.sales;
  late DateTimeRange _range = _lastDays(7);

  static DateTimeRange _lastDays(int days) {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    return DateTimeRange(
      start: today.subtract(Duration(days: days - 1)),
      end: today,
    );
  }

  Future<void> _pickRange() async {
    final picked = await showDateRangePicker(
      context: context,
      firstDate: DateTime.now().subtract(const Duration(days: 365 * 2)),
      lastDate: DateTime.now(),
      initialDateRange: _range,
    );
    if (picked != null) setState(() => _range = picked);
  }

  /// Queues a CSV export of what the current tab shows. It is prepared in the
  /// background; a notification says when it can be downloaded.
  Future<void> _export(int storeId) async {
    final kind = switch (_tab) {
      _Tab.sales => ExportKind.orders,
      _Tab.purchases => ExportKind.purchaseOrders,
      _Tab.stock => ExportKind.stock,
    };
    final messenger = ScaffoldMessenger.of(context);
    try {
      await ref
          .read(exportRepositoryProvider)
          .request(storeId, kind, from: _range.start, to: _range.end);
      ref.invalidate(exportsProvider);
      messenger.showSnackBar(
        SnackBar(
          content: const Text(
            'Export queued. We will notify you when it is ready.',
          ),
          action: SnackBarAction(
            label: 'View',
            onPressed: () => GoRouter.maybeOf(context)?.push('/exports'),
          ),
        ),
      );
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  String _fmt(DateTime d) =>
      '${d.day.toString().padLeft(2, '0')}/${d.month.toString().padLeft(2, '0')}';

  @override
  Widget build(BuildContext context) {
    final stores = ref.watch(authControllerProvider).valueOrNull?.stores ?? [];
    final storeId = ref.watch(reportStoreProvider);

    if (storeId == null) {
      return Scaffold(
        appBar: AppBar(title: const Text('Reports')),
        body: const StateMessage(
          icon: Icons.store_outlined,
          text: 'You are not assigned to any store',
        ),
      );
    }
    final key = (storeId: storeId, from: _range.start, to: _range.end);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Reports'),
        actions: [
          IconButton(
            key: const Key('report-export'),
            tooltip: 'Export CSV',
            icon: const Icon(Icons.file_download_outlined),
            onPressed: () => _export(storeId),
          ),
          IconButton(
            tooltip: 'My exports',
            icon: const Icon(Icons.folder_open_outlined),
            onPressed: () => GoRouter.maybeOf(context)?.push('/exports'),
          ),
        ],
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
            child: Row(
              children: [
                if (stores.length > 1) ...[
                  Expanded(
                    child: DropdownButtonFormField<int>(
                      key: const Key('report-store'),
                      initialValue: storeId,
                      decoration: const InputDecoration(labelText: 'Store'),
                      items: [
                        for (final s in stores)
                          DropdownMenuItem(value: s.id, child: Text(s.name)),
                      ],
                      onChanged: (id) =>
                          ref.read(reportStoreProvider.notifier).state = id,
                    ),
                  ),
                  const SizedBox(width: 8),
                ],
                OutlinedButton.icon(
                  key: const Key('report-range'),
                  icon: const Icon(Icons.date_range),
                  label: Text('${_fmt(_range.start)} – ${_fmt(_range.end)}'),
                  onPressed: _tab == _Tab.stock ? null : _pickRange,
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(12),
            child: SegmentedButton<_Tab>(
              segments: const [
                ButtonSegment(value: _Tab.sales, label: Text('Sales')),
                ButtonSegment(value: _Tab.purchases, label: Text('Purchases')),
                ButtonSegment(value: _Tab.stock, label: Text('Stock')),
              ],
              selected: {_tab},
              onSelectionChanged: (s) => setState(() => _tab = s.first),
            ),
          ),
          Expanded(
            child: switch (_tab) {
              _Tab.sales => _SalesTab(ref.watch(salesReportProvider(key))),
              _Tab.purchases => _PurchasesTab(
                ref.watch(purchaseReportProvider(key)),
              ),
              _Tab.stock => _StockTab(ref.watch(stockReportProvider(storeId))),
            },
          ),
        ],
      ),
    );
  }
}

/// Shows loading / error (with retry) / data for one report.
class _Async<T> extends StatelessWidget {
  const _Async(this.value, this.builder, {required this.onRetry});
  final AsyncValue<T> value;
  final Widget Function(T data) builder;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) => value.when(
    skipLoadingOnRefresh: true,
    loading: () => const Center(child: CircularProgressIndicator()),
    error: (e, _) => StateMessage(
      icon: Icons.error_outline,
      text: e is ApiException ? e.message : 'Something went wrong',
      actionLabel: 'Retry',
      onAction: onRetry,
    ),
    data: builder,
  );
}

class _Figures extends StatelessWidget {
  const _Figures(this.items);
  final List<(String, String)> items;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: 12,
    runSpacing: 12,
    children: [
      for (final (label, value) in items)
        SizedBox(
          width: 160,
          child: Card(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(label, style: Theme.of(context).textTheme.bodySmall),
                  const SizedBox(height: 4),
                  Text(
                    value,
                    key: Key('figure-$label'),
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                ],
              ),
            ),
          ),
        ),
    ],
  );
}

class _SalesTab extends ConsumerWidget {
  const _SalesTab(this.value);
  final AsyncValue<SalesReport> value;

  @override
  Widget build(BuildContext context, WidgetRef ref) => _Async(value, (r) {
    final s = r.summary;
    final maxDay = r.byDay.fold(0, (m, d) => d.revenue > m ? d.revenue : m);
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        _Figures([
          ('Revenue', formatVnd(s.revenue)),
          ('Net of VAT', formatVnd(s.netRevenue)),
          ('Gross profit', formatVnd(s.grossProfit)),
          ('Orders', '${s.ordersCount}'),
          ('Average order', formatVnd(s.averageOrderValue)),
          ('Discounts', formatVnd(s.discounts)),
          (
            'Cancelled',
            '${s.cancelledCount} · ${formatVnd(s.cancelledAmount)}',
          ),
          if (s.returnsCount > 0) ...[
            ('Returned', '${s.returnsCount} · ${formatVnd(s.returnsAmount)}'),
            ('Revenue after returns', formatVnd(s.revenueAfterReturns)),
            ('Profit after returns', formatVnd(s.grossProfitAfterReturns)),
          ],
        ]),
        if (s.costMissingLines > 0)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: Text(
              '${s.costMissingLines} lines were sold before a cost price was set: '
              'profit is overstated for them.',
              style: TextStyle(color: Colors.orange.shade900),
            ),
          ),
        const SizedBox(height: 16),
        Text('By day', style: Theme.of(context).textTheme.titleSmall),
        for (final d in r.byDay)
          ListTile(
            dense: true,
            contentPadding: EdgeInsets.zero,
            title: Text(d.date),
            subtitle: LinearProgressIndicator(
              value: maxDay == 0 ? 0 : d.revenue / maxDay,
            ),
            trailing: Text('${d.ordersCount} · ${formatVnd(d.revenue)}'),
          ),
        const SizedBox(height: 16),
        Text('Best sellers', style: Theme.of(context).textTheme.titleSmall),
        if (r.topProducts.isEmpty)
          const Padding(
            padding: EdgeInsets.symmetric(vertical: 8),
            child: Text('No sales in this period'),
          ),
        for (final p in r.topProducts)
          ListTile(
            dense: true,
            contentPadding: EdgeInsets.zero,
            title: Text(p.name),
            subtitle: Text('${p.sku} · ${p.quantity} sold'),
            trailing: Text(formatVnd(p.revenue)),
          ),
        const SizedBox(height: 16),
        Text('By cashier', style: Theme.of(context).textTheme.titleSmall),
        for (final c in r.byCashier)
          ListTile(
            dense: true,
            contentPadding: EdgeInsets.zero,
            title: Text(c.name),
            trailing: Text('${c.ordersCount} · ${formatVnd(c.revenue)}'),
          ),
        const SizedBox(height: 16),
        Text('Payments', style: Theme.of(context).textTheme.titleSmall),
        for (final p in r.payments)
          ListTile(
            dense: true,
            contentPadding: EdgeInsets.zero,
            title: Text(_methodLabel(p.method)),
            trailing: Text('${p.count} · ${formatVnd(p.amount)}'),
          ),
      ],
    );
  }, onRetry: () => ref.invalidate(salesReportProvider));
}

String _methodLabel(String m) => switch (m) {
  'cash' => 'Cash',
  'bank_transfer' => 'Bank transfer',
  'card' => 'Card',
  _ => m,
};

class _PurchasesTab extends ConsumerWidget {
  const _PurchasesTab(this.value);
  final AsyncValue<PurchaseReport> value;

  @override
  Widget build(BuildContext context, WidgetRef ref) => _Async(
    value,
    (r) => ListView(
      padding: const EdgeInsets.all(16),
      children: [
        _Figures([
          ('Received', formatVnd(r.summary.receivedTotal)),
          ('Receipts', '${r.summary.receiptsCount}'),
          ('Open orders', '${r.summary.openOrdersCount}'),
          ('Still expected', formatVnd(r.summary.outstandingAmount)),
        ]),
        const SizedBox(height: 16),
        Text('By supplier', style: Theme.of(context).textTheme.titleSmall),
        if (r.bySupplier.isEmpty)
          const Padding(
            padding: EdgeInsets.symmetric(vertical: 8),
            child: Text('Nothing received in this period'),
          ),
        for (final s in r.bySupplier)
          ListTile(
            dense: true,
            contentPadding: EdgeInsets.zero,
            title: Text(s.name),
            subtitle: Text('${s.receiptsCount} receipts'),
            trailing: Text(formatVnd(s.total)),
          ),
      ],
    ),
    onRetry: () => ref.invalidate(purchaseReportProvider),
  );
}

class _StockTab extends ConsumerWidget {
  const _StockTab(this.value);
  final AsyncValue<StockReport> value;

  @override
  Widget build(BuildContext context, WidgetRef ref) => _Async(
    value,
    (r) => ListView(
      padding: const EdgeInsets.all(16),
      children: [
        _Figures([
          ('Stock value (cost)', formatVnd(r.summary.valueAtCost)),
          ('Units', '${r.summary.units}'),
          ('Products', '${r.summary.variantsCount}'),
          ('Out of stock', '${r.summary.outOfStockCount}'),
          ('Low stock', '${r.summary.lowStockCount}'),
        ]),
        if (r.summary.costMissingCount > 0)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: Text(
              '${r.summary.costMissingCount} products in stock have no cost price '
              'and count as 0 in the value.',
              style: TextStyle(color: Colors.orange.shade900),
            ),
          ),
        const SizedBox(height: 16),
        Text('Low stock', style: Theme.of(context).textTheme.titleSmall),
        if (r.lowStock.isEmpty)
          const Padding(
            padding: EdgeInsets.symmetric(vertical: 8),
            child: Text('Nothing below its threshold'),
          ),
        for (final i in r.lowStock)
          ListTile(
            dense: true,
            contentPadding: EdgeInsets.zero,
            title: Text(i.name),
            subtitle: Text(i.sku),
            trailing: Text('${i.quantity} / ${i.threshold}'),
          ),
      ],
    ),
    onRetry: () => ref.invalidate(stockReportProvider),
  );
}
