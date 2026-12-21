import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/stock.dart';
import 'adjust_stock_dialog.dart';
import 'inventory_controller.dart';
import '../../../core/l10n/locale_controller.dart';

/// Stock movements of one variant in one store (newest first).
class StockLedgerPage extends ConsumerWidget {
  const StockLedgerPage({
    super.key,
    required this.storeId,
    required this.variantId,
    this.level,
  });

  final int storeId;
  final int variantId;
  final StockLevel? level;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final key = (storeId: storeId, variantId: variantId);
    final ledger = ref.watch(stockLedgerProvider(key));
    final canAdjust =
        ref
            .watch(authControllerProvider)
            .valueOrNull
            ?.can('inventory.adjust') ??
        false;
    // Latest balance = newest ledger row (falls back to the list value).
    final current =
        ledger.valueOrNull?.firstOrNull?.quantityAfter ?? level?.quantity ?? 0;

    return Scaffold(
      appBar: AppBar(
        title: Text(level?.displayName ?? context.l10n.ledgerTitle),
      ),
      floatingActionButton: canAdjust
          ? FloatingActionButton.extended(
              icon: const Icon(Icons.tune),
              label: Text(context.l10n.ledgerAdjust),
              onPressed: () => showDialog<bool>(
                context: context,
                builder: (_) => AdjustStockDialog(
                  variantId: variantId,
                  title: level?.displayName ?? context.l10n.ledgerAdjustTitle,
                  currentQuantity: current,
                  onSubmit: (input) =>
                      ref.read(stockAdjusterProvider).adjust(storeId, input),
                ),
              ),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(stockLedgerProvider(key).future),
        child: ledger.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (e, _) => StateMessage(
            icon: Icons.error_outline,
            text: e is ApiException
                ? e.message
                : context.l10n.commonSomethingWentWrong,
          ),
          data: (rows) => rows.isEmpty
              ? StateMessage(
                  icon: Icons.history,
                  text: context.l10n.ledgerEmpty,
                )
              : ListView.separated(
                  physics: const AlwaysScrollableScrollPhysics(),
                  itemCount: rows.length,
                  separatorBuilder: (_, _) => const Divider(height: 1),
                  itemBuilder: (context, i) => _MovementTile(rows[i]),
                ),
        ),
      ),
    );
  }
}

class _MovementTile extends StatelessWidget {
  const _MovementTile(this.m);
  final StockMovement m;

  @override
  Widget build(BuildContext context) {
    final change = m.quantityChange > 0
        ? '+${m.quantityChange}'
        : '${m.quantityChange}';
    final date = m.createdAt.toString().substring(0, 16);
    return ListTile(
      title: Text(m.localizedType(context.l10n)),
      subtitle: Text(
        [
          date,
          if (m.userName != null) m.userName!,
          if (m.note != null) m.note!,
        ].join(' · '),
      ),
      trailing: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Text(
            change,
            style: TextStyle(
              fontWeight: FontWeight.bold,
              color: m.quantityChange > 0 ? Colors.green.shade700 : Colors.red,
            ),
          ),
          Text('→ ${m.quantityAfter}'),
        ],
      ),
    );
  }
}
