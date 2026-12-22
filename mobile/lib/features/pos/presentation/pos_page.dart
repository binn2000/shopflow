import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../auth/presentation/auth_controller.dart';
import '../../cash/presentation/cash_controller.dart';
import '../../customers/domain/customer.dart';
import '../../orders/domain/order.dart';
import '../../orders/presentation/orders_controller.dart';
import '../../inventory/presentation/inventory_controller.dart';
import '../../products/presentation/products_controller.dart';
import '../domain/cart.dart';
import '../domain/pricing.dart';
import '../../offline/presentation/offline_banner.dart';
import '../../offline/presentation/offline_controller.dart';
import '../../products/domain/product_variant.dart';
import 'approval_dialog.dart';
import 'cart_controller.dart';
import 'customer_picker_dialog.dart';
import 'discount_dialog.dart';
import 'payment_dialog.dart';
import '../../../core/l10n/locale_controller.dart';

/// Point of sale: scan / type SKU or barcode, adjust lines and discounts,
/// charge (payment dialog → checkout; the server recalculates everything).
/// Wide screens (tablet / web, TASK-037) show cart and summary side by side.
class PosPage extends ConsumerStatefulWidget {
  const PosPage({super.key});

  @override
  ConsumerState<PosPage> createState() => _PosPageState();
}

class _PosPageState extends ConsumerState<PosPage> {
  final _code = TextEditingController();
  final _codeFocus = FocusNode();
  String? _scanError;

  @override
  void dispose() {
    _code.dispose();
    _codeFocus.dispose();
    super.dispose();
  }

  Future<void> _scan() async {
    final code = _code.text.trim();
    if (code.isEmpty) return;
    setState(() => _scanError = null);
    try {
      final hit = await _lookup(code);
      ref.read(cartControllerProvider.notifier).add(hit);
      _code.clear();
    } on ApiException catch (e) {
      setState(
        () => _scanError = e.statusCode == 404
            ? context.l10n.posNoSellableProduct(code)
            : e.message,
      );
    }
    _codeFocus.requestFocus(); // ready for the next scan
  }

  /// Asks the server; when it cannot be reached, the copy of the catalog kept on this device answers (ADR-035).
  Future<VariantLookup> _lookup(String code) async {
    final miss = context.l10n.offlineOfflineScanMiss(code);
    try {
      return await ref.read(productRepositoryProvider).lookupByCode(code);
    } on ApiException catch (e) {
      if (e.statusCode != null) rethrow;
      final local = await ref
          .read(offlineControllerProvider.notifier)
          .lookupLocally(code);
      if (local == null) {
        throw ApiException(message: miss, statusCode: 404);
      }
      return local;
    }
  }

  @override
  Widget build(BuildContext context) {
    final cart = ref.watch(cartControllerProvider);
    final stores = ref.watch(authControllerProvider).valueOrNull?.stores ?? [];

    final scanner = Column(
      children: [
        const OfflineBanner(),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
          child: TextField(
            key: const Key('pos-code'),
            controller: _code,
            focusNode: _codeFocus,
            autofocus: true,
            decoration: InputDecoration(
              prefixIcon: const Icon(Icons.qr_code_scanner),
              hintText: context.l10n.posScanHint,
              errorText: _scanError,
            ),
            textInputAction: TextInputAction.done,
            onSubmitted: (_) => _scan(),
          ),
        ),
      ],
    );

    return Scaffold(
      appBar: AppBar(
        title: Text(context.l10n.navPos),
        actions: [
          if (stores.length > 1 && cart.storeId != null)
            Padding(
              padding: const EdgeInsets.only(right: 8),
              child: DropdownButton<int>(
                key: const Key('pos-store'),
                value: cart.storeId,
                underline: const SizedBox.shrink(),
                items: [
                  for (final s in stores)
                    DropdownMenuItem(value: s.id, child: Text(s.name)),
                ],
                onChanged: (id) => id == null
                    ? null
                    : ref.read(cartControllerProvider.notifier).setStore(id),
              ),
            ),
        ],
      ),
      body: cart.storeId == null
          ? Center(child: Text(context.l10n.posNotAssigned))
          : LayoutBuilder(
              builder: (context, c) {
                if (c.maxWidth >= 900) {
                  return Row(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Expanded(
                        flex: 3,
                        child: Column(
                          children: [
                            _DrawerBanner(storeId: cart.storeId!),
                            scanner,
                            const Expanded(child: _CartList()),
                          ],
                        ),
                      ),
                      const VerticalDivider(width: 1),
                      const SizedBox(width: 380, child: _Summary()),
                    ],
                  );
                }
                return Column(
                  children: [
                    _DrawerBanner(storeId: cart.storeId!),
                    scanner,
                    const Expanded(child: _CartList()),
                    const Divider(height: 1),
                    const _Summary(),
                  ],
                );
              },
            ),
    );
  }
}

/// Reminder for the person at the till: cash is tracked per shift, so the drawer should be open (ADR-031).
/// Shown only to users who may open it, only when it is closed.
class _DrawerBanner extends ConsumerWidget {
  const _DrawerBanner({required this.storeId});
  final int storeId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).valueOrNull;
    if (!(user?.can('cash.manage') ?? false)) return const SizedBox.shrink();
    final shift = ref.watch(currentShiftProvider(storeId)).valueOrNull;
    final loaded = ref.watch(currentShiftProvider(storeId)).hasValue;
    if (!loaded || shift != null) return const SizedBox.shrink();
    return Container(
      key: const Key('pos-drawer-banner'),
      width: double.infinity,
      color: Colors.orange.shade100,
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
      child: Row(
        children: [
          const Icon(Icons.lock_outline, size: 18),
          const SizedBox(width: 8),
          Expanded(child: Text(context.l10n.posDrawerClosed)),
          TextButton(
            key: const Key('pos-drawer-open'),
            onPressed: () => context.push('/cash'),
            child: Text(context.l10n.posOpenDrawer),
          ),
        ],
      ),
    );
  }
}

class _CartList extends ConsumerWidget {
  const _CartList();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final cart = ref.watch(cartControllerProvider);
    final pricing = cart.pricing;
    if (cart.isEmpty) {
      return Center(child: Text(context.l10n.posScanToStart));
    }
    return ListView.separated(
      itemCount: cart.lines.length,
      separatorBuilder: (_, _) => const Divider(height: 1),
      itemBuilder: (context, i) {
        final line = cart.lines[i];
        final priced = pricing.lines[i];
        return ListTile(
          key: ValueKey('line-${line.variantId}'),
          title: Text(line.displayName),
          subtitle: Text(
            [
              '${formatVnd(line.unitPrice)} × ${line.quantity}',
              if (priced.lineDiscount > 0)
                '− ${formatVnd(priced.lineDiscount)}',
            ].join('  '),
          ),
          leading: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              IconButton(
                tooltip: context.l10n.posLess,
                icon: const Icon(Icons.remove_circle_outline),
                onPressed: () => ref
                    .read(cartControllerProvider.notifier)
                    .setQuantity(line.variantId, line.quantity - 1),
              ),
              Text('${line.quantity}', key: Key('qty-${line.variantId}')),
              IconButton(
                tooltip: context.l10n.posMore,
                icon: const Icon(Icons.add_circle_outline),
                onPressed: () => ref
                    .read(cartControllerProvider.notifier)
                    .setQuantity(line.variantId, line.quantity + 1),
              ),
            ],
          ),
          trailing: Text(
            formatVnd(priced.net),
            style: Theme.of(context).textTheme.titleMedium,
          ),
          onTap: () => _editLineDiscount(context, ref, line, priced.gross),
        );
      },
    );
  }

  Future<void> _editLineDiscount(
    BuildContext context,
    WidgetRef ref,
    CartLine line,
    int gross,
  ) async {
    final config = ref.read(posConfigProvider).valueOrNull ?? const PosConfig();
    final result = await showDialog<DiscountResult>(
      context: context,
      builder: (_) => DiscountDialog(
        title: context.l10n.posLineDiscountTitle(line.displayName),
        base: gross,
        maxPercent: config.cashierMaxDiscountPercent,
        canOverride: config.canOverrideDiscount,
        current: line.discount,
      ),
    );
    if (result != null) {
      ref
          .read(cartControllerProvider.notifier)
          .setLineDiscount(line.variantId, result.discount);
    }
  }
}

class _Summary extends ConsumerWidget {
  const _Summary();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final cart = ref.watch(cartControllerProvider);
    final p = cart.pricing;
    final needsApproval = ref.watch(cartNeedsApprovalProvider);
    final config =
        ref.watch(posConfigProvider).valueOrNull ?? const PosConfig();
    final controller = ref.read(cartControllerProvider.notifier);

    Widget row(String label, int amount, {Key? key, bool bold = false}) {
      final style = bold ? Theme.of(context).textTheme.titleLarge : null;
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 2),
        child: Row(
          children: [
            Expanded(child: Text(label, style: style)),
            Text(formatVnd(amount), key: key, style: style),
          ],
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          ActionChip(
            key: const Key('pos-customer'),
            avatar: const Icon(Icons.person_outline),
            label: Text(cart.customer?.name ?? context.l10n.posWalkIn),
            onPressed: () async {
              final picked = await showDialog<Customer>(
                context: context,
                builder: (_) => const CustomerPickerDialog(),
              );
              if (picked != null) controller.setCustomer(picked);
            },
          ),
          const SizedBox(height: 8),
          if (p.lineDiscountTotal > 0) row(context.l10n.posItems, p.grossTotal),
          if (p.lineDiscountTotal > 0)
            row(context.l10n.posLineDiscounts, -p.lineDiscountTotal),
          row(
            context.l10n.posSubtotal,
            p.subtotal,
            key: const Key('pos-subtotal'),
          ),
          InkWell(
            key: const Key('pos-order-discount'),
            onTap: cart.isEmpty
                ? null
                : () async {
                    final result = await showDialog<DiscountResult>(
                      context: context,
                      builder: (_) => DiscountDialog(
                        title: context.l10n.posOrderDiscount,
                        base: p.subtotal,
                        maxPercent: config.cashierMaxDiscountPercent,
                        canOverride: config.canOverrideDiscount,
                        current: cart.orderDiscount,
                      ),
                    );
                    if (result != null) {
                      controller.setOrderDiscount(result.discount);
                    }
                  },
            child: row(
              cart.orderDiscount?.type == DiscountType.percent
                  ? context.l10n.posOrderDiscountPercent(
                      cart.orderDiscount!.value,
                    )
                  : context.l10n.posOrderDiscount,
              -p.orderDiscount,
            ),
          ),
          const Divider(),
          row(
            context.l10n.posTotal,
            p.total,
            key: const Key('pos-total'),
            bold: true,
          ),
          for (final e in p.vatByRate.entries)
            if (e.value > 0)
              Text(
                context.l10n.posInclVat('${e.key}', formatVnd(e.value)),
                style: Theme.of(context).textTheme.bodySmall,
              ),
          if (cart.approval != null)
            Text(
              context.l10n.posDiscountApprovedBy(cart.approval!.approverName),
              style: TextStyle(color: Colors.green.shade800),
            ),
          if (needsApproval)
            Card(
              color: Colors.orange.shade50,
              child: ListTile(
                key: const Key('pos-needs-approval'),
                leading: const Icon(Icons.lock_outline),
                title: Text(
                  context.l10n.posDiscountNeedsApproval(
                    config.cashierMaxDiscountPercent,
                  ),
                ),
                trailing: TextButton(
                  onPressed: () => showDialog<DiscountApprovalGrant>(
                    context: context,
                    builder: (_) => const ApprovalDialog(),
                  ),
                  child: Text(context.l10n.posApprove),
                ),
              ),
            ),
          const SizedBox(height: 8),
          Row(
            children: [
              OutlinedButton(
                onPressed: cart.isEmpty ? null : controller.clear,
                child: Text(context.l10n.posClear),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: FilledButton(
                  key: const Key('pos-charge'),
                  onPressed: cart.isEmpty || needsApproval
                      ? null
                      : () => _charge(context, ref),
                  child: Text(
                    cart.isEmpty
                        ? context.l10n.posCharge
                        : context.l10n.posChargeAmount(formatVnd(p.total)),
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Future<void> _charge(BuildContext context, WidgetRef ref) async {
    final order = await showDialog<Order>(
      context: context,
      barrierDismissible: false,
      builder: (_) => const PaymentDialog(),
    );
    if (order == null || !context.mounted) return;
    ref.read(cartControllerProvider.notifier).clear(); // new sale, new key
    ref.invalidate(orderListProvider);
    // Stock went down by the sale: this device's stock screens reload too.
    ref.invalidate(stockControllerProvider);
    ref.invalidate(stockLedgerProvider);
    await showDialog<void>(
      context: context,
      builder: (_) => ReceiptDialog(order: order),
    );
  }
}
