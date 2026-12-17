import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../../shared/widgets/paged_list_view.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../../orders/presentation/orders_page.dart' show formatDateTime;
import '../domain/cash_shift.dart';
import 'cash_controller.dart';
import 'cash_dialogs.dart';

/// The cash drawer (ADR-031): open it with a float, pay cash in and out, close it with the counted cash. Managers
/// also see the history of closed shifts with every difference.
class CashPage extends ConsumerWidget {
  const CashPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).valueOrNull;
    final stores = user?.stores ?? const [];
    final storeId = ref.watch(cashStoreProvider);
    final canManage = user?.can('cash.manage') ?? false;
    final canSeeHistory = user?.can('cash.view') ?? false;

    if (storeId == null) {
      return Scaffold(
        appBar: AppBar(title: const Text('Cash drawer')),
        body: const StateMessage(
          icon: Icons.store_outlined,
          text: 'You are not assigned to any store',
        ),
      );
    }
    final current = ref.watch(currentShiftProvider(storeId));

    return Scaffold(
      appBar: AppBar(title: const Text('Cash drawer')),
      body: RefreshIndicator(
        onRefresh: () async {
          ref.invalidate(shiftHistoryProvider(storeId));
          return ref.refresh(currentShiftProvider(storeId).future);
        },
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.all(16),
          children: [
            if (stores.length > 1)
              DropdownButtonFormField<int>(
                key: const Key('cash-store'),
                initialValue: storeId,
                decoration: const InputDecoration(labelText: 'Store'),
                items: [
                  for (final s in stores)
                    DropdownMenuItem(value: s.id, child: Text(s.name)),
                ],
                onChanged: (id) =>
                    ref.read(cashStoreProvider.notifier).state = id,
              ),
            current.when(
              loading: () => const Padding(
                padding: EdgeInsets.all(32),
                child: Center(child: CircularProgressIndicator()),
              ),
              error: (e, _) => StateMessage(
                icon: Icons.error_outline,
                text: e is ApiException ? e.message : 'Something went wrong',
                actionLabel: 'Retry',
                onAction: () => ref.invalidate(currentShiftProvider(storeId)),
              ),
              data: (shift) => shift == null
                  ? _Closed(storeId: storeId, canManage: canManage)
                  : _Open(shift: shift, canManage: canManage),
            ),
            if (canSeeHistory) ...[
              const SizedBox(height: 24),
              Text(
                'Closed shifts',
                style: Theme.of(context).textTheme.titleMedium,
              ),
              _History(storeId: storeId),
            ],
          ],
        ),
      ),
    );
  }
}

class _Closed extends ConsumerWidget {
  const _Closed({required this.storeId, required this.canManage});
  final int storeId;
  final bool canManage;

  @override
  Widget build(BuildContext context, WidgetRef ref) => Card(
    child: Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text(
            'The drawer is closed',
            key: Key('cash-closed'),
            style: TextStyle(fontSize: 18, fontWeight: FontWeight.w600),
          ),
          const Text(
            'Open it with the cash you start with to track every sale in cash.',
          ),
          if (canManage)
            Padding(
              padding: const EdgeInsets.only(top: 12),
              child: FilledButton.icon(
                key: const Key('cash-open'),
                icon: const Icon(Icons.lock_open),
                label: const Text('Open the drawer'),
                onPressed: () => showDialog<bool>(
                  context: context,
                  builder: (_) => OpenShiftDialog(storeId: storeId),
                ),
              ),
            ),
        ],
      ),
    ),
  );
}

class _Open extends ConsumerWidget {
  const _Open({required this.shift, required this.canManage});
  final CashShift shift;
  final bool canManage;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final s = shift.summary;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  '${shift.code} · opened ${formatDateTime(shift.openedAt)}'
                  '${shift.openedBy == null ? '' : ' by ${shift.openedBy}'}',
                  style: Theme.of(context).textTheme.bodySmall,
                ),
                const SizedBox(height: 8),
                const Text('Expected in the drawer'),
                Text(
                  formatVnd(s?.expectedCash ?? shift.openingFloat),
                  key: const Key('cash-expected'),
                  style: Theme.of(context).textTheme.headlineMedium,
                ),
                if (s != null) ..._breakdown(s),
              ],
            ),
          ),
        ),
        if (canManage)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8),
            child: Wrap(
              spacing: 8,
              children: [
                OutlinedButton.icon(
                  key: const Key('cash-movement'),
                  icon: const Icon(Icons.swap_vert),
                  label: const Text('Cash in / out'),
                  onPressed: () => showDialog<bool>(
                    context: context,
                    builder: (_) => MovementDialog(
                      storeId: shift.storeId,
                      shiftId: shift.id,
                      expectedCash: s?.expectedCash ?? shift.openingFloat,
                    ),
                  ),
                ),
                FilledButton.icon(
                  key: const Key('cash-close'),
                  icon: const Icon(Icons.lock_outline),
                  label: const Text('Close the drawer'),
                  onPressed: () => showDialog<bool>(
                    context: context,
                    builder: (_) => CloseShiftDialog(shift: shift),
                  ),
                ),
              ],
            ),
          ),
        if (shift.movements.isNotEmpty) ...[
          Text(
            'Cash in and out',
            style: Theme.of(context).textTheme.titleSmall,
          ),
          for (final m in shift.movements)
            ListTile(
              key: ValueKey('movement-${m.id}'),
              contentPadding: EdgeInsets.zero,
              dense: true,
              title: Text('${m.type.label} · ${m.reason}'),
              subtitle: Text(
                [formatDateTime(m.createdAt), ?m.createdBy].join(' · '),
              ),
              trailing: Text(
                m.type == CashMovementType.payIn
                    ? formatVnd(m.amount)
                    : '− ${formatVnd(m.amount)}',
              ),
            ),
        ],
      ],
    );
  }

  List<Widget> _breakdown(ShiftSummary s) {
    Widget row(String label, int amount, {bool negative = false}) => Row(
      children: [
        Expanded(child: Text(label)),
        Text(
          negative && amount > 0 ? '− ${formatVnd(amount)}' : formatVnd(amount),
        ),
      ],
    );
    return [
      const Divider(),
      row('Opening float', s.openingFloat),
      row('Cash sales (${s.ordersCount} sales in all)', s.cashSales),
      if (s.cashCancellations > 0)
        row(
          'Given back for cancelled sales',
          s.cashCancellations,
          negative: true,
        ),
      if (s.cashReturns > 0)
        row('Refunded for returns', s.cashReturns, negative: true),
      if (s.payIn > 0) row('Paid in', s.payIn),
      if (s.payOut > 0) row('Paid out', s.payOut, negative: true),
      if (s.cardSales > 0 || s.bankTransferSales > 0)
        Padding(
          padding: const EdgeInsets.only(top: 4),
          child: Text(
            'Not in the drawer: card ${formatVnd(s.cardSales)} · transfers ${formatVnd(s.bankTransferSales)}',
            style: const TextStyle(fontSize: 12),
          ),
        ),
    ];
  }
}

class _History extends ConsumerWidget {
  const _History({required this.storeId});
  final int storeId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final list = ref.watch(shiftHistoryProvider(storeId));
    return list.when(
      loading: () => const Padding(
        padding: EdgeInsets.all(16),
        child: Center(child: CircularProgressIndicator()),
      ),
      error: (e, _) => StateMessage(
        icon: Icons.error_outline,
        text: e is ApiException ? e.message : 'Something went wrong',
        actionLabel: 'Retry',
        onAction: () => ref.invalidate(shiftHistoryProvider(storeId)),
      ),
      data: (page) => page.items.isEmpty
          ? const Padding(
              padding: EdgeInsets.all(16),
              child: Text('No closed shifts yet'),
            )
          : SizedBox(
              height: 360,
              child: PagedListView<CashShift>(
                list: page,
                onLoadMore: () =>
                    ref.read(shiftHistoryProvider(storeId).notifier).loadMore(),
                onRetry: () => ref
                    .read(shiftHistoryProvider(storeId).notifier)
                    .retryLoadMore(),
                itemBuilder: (context, s) => ListTile(
                  key: ValueKey('shift-${s.id}'),
                  title: Text('${s.code} · ${formatDateTime(s.openedAt)}'),
                  subtitle: Text(
                    [
                      ?s.openedBy,
                      'counted ${formatVnd(s.countedCash ?? 0)}',
                    ].join(' · '),
                  ),
                  trailing: _DifferenceLabel(s.difference),
                  onTap: () => context.push('/cash/${s.storeId}/${s.id}'),
                ),
              ),
            ),
    );
  }
}

class _DifferenceLabel extends StatelessWidget {
  const _DifferenceLabel(this.difference);
  final int? difference;

  @override
  Widget build(BuildContext context) {
    final d = difference ?? 0;
    if (d == 0) {
      return const Text('Balanced', style: TextStyle(color: Colors.green));
    }
    return Text(
      d < 0 ? 'Short ${formatVnd(-d)}' : 'Over ${formatVnd(d)}',
      style: TextStyle(
        color: d < 0 ? Colors.red.shade700 : Colors.orange.shade800,
        fontWeight: FontWeight.w600,
      ),
    );
  }
}

/// One closed (or any) shift: the breakdown, the counted cash and the movements.
class ShiftDetailPage extends ConsumerWidget {
  const ShiftDetailPage({
    super.key,
    required this.storeId,
    required this.shiftId,
  });
  final int storeId;
  final int shiftId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final key = (storeId: storeId, id: shiftId);
    final detail = ref.watch(shiftDetailProvider(key));
    return Scaffold(
      appBar: AppBar(title: Text(detail.valueOrNull?.code ?? 'Shift')),
      body: detail.when(
        loading: () => const Center(child: CircularProgressIndicator()),
        error: (e, _) => StateMessage(
          icon: Icons.error_outline,
          text: e is ApiException ? e.message : 'Something went wrong',
          actionLabel: 'Retry',
          onAction: () => ref.invalidate(shiftDetailProvider(key)),
        ),
        data: (s) {
          Widget row(String l, String v, {Key? key}) => Row(
            children: [
              Expanded(child: Text(l)),
              Text(v, key: key),
            ],
          );
          final sum = s.summary;
          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              Text(
                'Opened ${formatDateTime(s.openedAt)}'
                '${s.openedBy == null ? '' : ' by ${s.openedBy}'}',
              ),
              if (s.closedAt != null)
                Text(
                  'Closed ${formatDateTime(s.closedAt!)}'
                  '${s.closedBy == null ? '' : ' by ${s.closedBy}'}',
                ),
              const Divider(height: 24),
              row('Opening float', formatVnd(s.openingFloat)),
              if (sum != null) ...[
                row('Cash sales', formatVnd(sum.cashSales)),
                if (sum.cashCancellations > 0)
                  row(
                    'Given back (cancelled)',
                    '− ${formatVnd(sum.cashCancellations)}',
                  ),
                if (sum.cashReturns > 0)
                  row('Refunded (returns)', '− ${formatVnd(sum.cashReturns)}'),
                if (sum.payIn > 0) row('Paid in', formatVnd(sum.payIn)),
                if (sum.payOut > 0)
                  row('Paid out', '− ${formatVnd(sum.payOut)}'),
              ],
              const Divider(height: 24),
              row(
                'Expected',
                formatVnd(s.expectedCash ?? sum?.expectedCash ?? 0),
                key: const Key('shift-expected'),
              ),
              if (s.countedCash != null)
                row(
                  'Counted',
                  formatVnd(s.countedCash!),
                  key: const Key('shift-counted'),
                ),
              if (s.difference != null)
                Align(
                  alignment: Alignment.centerRight,
                  child: _DifferenceLabel(s.difference),
                ),
              if (s.closeNote != null) Text('Note: ${s.closeNote}'),
              if (s.movements.isNotEmpty) ...[
                const Divider(height: 24),
                for (final m in s.movements)
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    dense: true,
                    title: Text('${m.type.label} · ${m.reason}'),
                    trailing: Text(
                      m.type == CashMovementType.payIn
                          ? formatVnd(m.amount)
                          : '− ${formatVnd(m.amount)}',
                    ),
                  ),
              ],
            ],
          );
        },
      ),
    );
  }
}
