import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../auth/presentation/auth_controller.dart';
import '../../customers/domain/customer.dart';
import '../../orders/domain/order.dart';
import '../../orders/presentation/orders_controller.dart';
import '../../pos/domain/cart.dart';
import '../../pos/domain/payment_plan.dart';
import '../../pos/presentation/cart_controller.dart';
import '../../products/domain/product_variant.dart';
import '../domain/pending_sale.dart';
import 'offline_providers.dart';

/// Why a sale could not be taken offline (the cashier is told to get online).
class OfflineSaleRefused implements Exception {
  const OfflineSaleRefused(this.reason, {this.limit});
  final OfflineRefusal reason;
  final OfflineLimit? limit;
}

enum OfflineRefusal { needsApproval, limitReached, notSignedIn }

class OfflineState {
  const OfflineState({
    this.sales = const [],
    this.syncing = false,
    this.catalogSize = 0,
  });

  final List<PendingSale> sales;
  final bool syncing;
  final int catalogSize;

  List<PendingSale> get waiting =>
      sales.where((s) => s.status == PendingStatus.pending).toList();
  List<PendingSale> get failed =>
      sales.where((s) => s.status == PendingStatus.failed).toList();

  OfflineState copyWith({
    List<PendingSale>? sales,
    bool? syncing,
    int? catalogSize,
  }) => OfflineState(
    sales: sales ?? this.sales,
    syncing: syncing ?? this.syncing,
    catalogSize: catalogSize ?? this.catalogSize,
  );
}

/// Offline selling (ADR-035): takes a sale online when it can and queues it when the server cannot be reached,
/// retries the queue in the background, and keeps the local catalog fresh.
class OfflineController extends Notifier<OfflineState> {
  Timer? _timer;
  static const _retryEvery = Duration(seconds: 30);
  static const _catalogMaxAge = Duration(minutes: 30);

  @override
  OfflineState build() {
    ref.onDispose(() => _timer?.cancel());
    final userId = ref.watch(authControllerProvider).valueOrNull?.id;
    if (userId == null) {
      _timer?.cancel();
      return const OfflineState();
    }
    _timer = Timer.periodic(_retryEvery, (_) => sync());
    Future<void>(() async {
      await _reload();
      await sync();
      await refreshCatalog();
    });
    return const OfflineState();
  }

  Future<void> _reload() async {
    final store = await ref.read(offlineStoreProvider.future);
    final sales = await store.sales();
    state = state.copyWith(
      sales: sales,
      catalogSize: await store.catalogSize(),
    );
  }

  /// Charges the cart: online if possible, otherwise queued on this device. Anything other than "server not
  /// reachable" (stock, validation, …) is the server's answer and is rethrown unchanged.
  Future<Order> checkout(Cart cart, List<PaymentInput> payments) async {
    try {
      return await ref.read(posRepositoryProvider).checkout(cart, payments);
    } on ApiException catch (e) {
      if (e.statusCode != null) rethrow;
      return _queue(cart, payments);
    }
  }

  Future<Order> _queue(Cart cart, List<PaymentInput> payments) async {
    final user = ref.read(authControllerProvider).valueOrNull;
    final storeId = cart.storeId;
    if (user == null || storeId == null) {
      throw const OfflineSaleRefused(OfflineRefusal.notSignedIn);
    }
    final config = await _config();
    // A manager's approval is a token that lives 30 minutes and is spent when the server sees it: it cannot
    // wait in a queue. A user allowed to discount freely is unaffected (ADR-035).
    if (cart.approval != null ||
        (!config.canOverrideDiscount &&
            cart.exceedsDiscountLimit(config.cashierMaxDiscountPercent))) {
      throw const OfflineSaleRefused(OfflineRefusal.needsApproval);
    }
    final store = await ref.read(offlineStoreProvider.future);
    final queue = await store.sales();
    final limit = OfflineLimits(
      maxHours: config.offlineMaxHours,
      maxOrders: config.offlineMaxOrders,
    ).blocking(queue, DateTime.now());
    if (limit != null) {
      throw OfflineSaleRefused(OfflineRefusal.limitReached, limit: limit);
    }

    final now = DateTime.now();
    final pricing = cart.pricing;
    final plan = PaymentPlan.of(pricing.total, payments);
    final nonCash = payments
        .where((p) => p.method != PaymentMethod.cash)
        .fold(0, (a, p) => a + p.amount);
    final storeName = user.stores
        .where((s) => s.id == storeId)
        .map((s) => s.name)
        .firstOrNull;

    final sale = PendingSale(
      saleKey: cart.saleKey,
      userId: user.id,
      storeId: storeId,
      soldAt: now,
      total: pricing.total,
      body: {
        'lines': [for (final l in cart.lines) l.toOfflineJson()],
        'order_discount': cart.orderDiscount?.toJson(),
        ...cart.customerJson(),
        'expected_total': pricing.total,
        'payments': [for (final p in payments) p.toJson()],
        // Sent by the online checkout too: a timed-out attempt then replays instead of conflicting.
        'discount_approval_token': null,
        'offline': true,
        'sold_at': now.toUtc().toIso8601String(),
      },
      receipt: {
        'store_name': storeName,
        'cashier_name': user.name,
        'customer_name': cart.customer?.name,
        'subtotal': pricing.subtotal,
        'line_discount_total': pricing.lineDiscountTotal,
        'order_discount': pricing.orderDiscount,
        'vat_total': pricing.vatTotal,
        'change_due': plan.change,
        'items': [
          for (var i = 0; i < cart.lines.length; i++)
            {
              'variant_id': cart.lines[i].variantId,
              'product_name': cart.lines[i].productName,
              'variant_name': cart.lines[i].variantName,
              'sku': cart.lines[i].sku,
              'unit_price': cart.lines[i].unitPrice,
              'quantity': cart.lines[i].quantity,
              'line_discount': pricing.lines[i].lineDiscount,
              'total': pricing.lines[i].total,
              'vat_rate': cart.lines[i].vatRate,
            },
        ],
        'payments': [
          for (final p in payments)
            {
              'method': p.method.value,
              'amount': p.method == PaymentMethod.cash
                  ? pricing.total - nonCash
                  : p.amount,
              'tendered': p.amount,
              'change': p.method == PaymentMethod.cash ? plan.change : 0,
              'reference': p.reference,
            },
        ],
      },
    );
    await store.addSale(sale);
    await _reload();
    return sale.toOrder();
  }

  /// Sends the queue now. Safe to call at any time; one pass at a time.
  Future<SyncOutcome> sync() async {
    final user = ref.read(authControllerProvider).valueOrNull;
    if (user == null || state.syncing) return SyncOutcome.skipped;
    state = state.copyWith(syncing: true);
    try {
      if ((await ref.read(offlineStoreProvider.future).then((s) => s.sales()))
          .isEmpty) {
        return SyncOutcome.nothingToSend;
      }
      final report = await (await ref.read(
        offlineSyncProvider.future,
      )).syncQueue(user.id);
      if (report.sent > 0) {
        ref.invalidate(orderListProvider);
      }
      return report.unreachable ? SyncOutcome.unreachable : SyncOutcome.done;
    } finally {
      await _reload();
      state = state.copyWith(syncing: false);
    }
  }

  /// Fetches the catalog when the local copy is missing or older than half an hour (or [force]).
  Future<void> refreshCatalog({bool force = false}) async {
    try {
      final store = await ref.read(offlineStoreProvider.future);
      final meta = await store.setting('catalog');
      final at = meta == null
          ? null
          : DateTime.tryParse(meta['synced_at'] as String? ?? '');
      if (!force &&
          at != null &&
          DateTime.now().difference(at) < _catalogMaxAge &&
          await store.catalogSize() > 0) {
        return;
      }
      final sync = await ref.read(offlineSyncProvider.future);
      await sync.refreshCatalog();
      final user = ref.read(authControllerProvider).valueOrNull;
      if (user?.can('customers.view') ?? false) await sync.refreshCustomers();
      await _reload();
    } on Object {
      // Best effort: offline now, or an answer we cannot read — keep the copy we have.
    }
  }

  /// A refused sale goes back in the queue for another try.
  Future<void> retry(String saleKey) async {
    final store = await ref.read(offlineStoreProvider.future);
    final sale = (await store.sales()).where((s) => s.saleKey == saleKey);
    for (final s in sale) {
      await store.updateSale(
        s.copyWith(status: PendingStatus.pending, clearError: true),
      );
    }
    await _reload();
    await sync();
  }

  /// Drops a refused sale after a person has dealt with it.
  Future<void> discard(String saleKey) async {
    final store = await ref.read(offlineStoreProvider.future);
    await store.removeSale(saleKey);
    await _reload();
  }

  /// Local copy of the catalog for scanning while the server cannot be reached.
  Future<VariantLookup?> lookupLocally(String code) async =>
      (await ref.read(offlineStoreProvider.future)).findByCode(code);

  Future<List<Customer>> searchCustomersLocally(String query) async =>
      (await ref.read(offlineStoreProvider.future)).searchCustomers(query);

  Future<PosConfig> _config() async {
    try {
      return await ref.read(posConfigProvider.future);
    } on ApiException {
      return const PosConfig();
    }
  }
}

enum SyncOutcome { skipped, nothingToSend, done, unreachable }

final offlineControllerProvider =
    NotifierProvider<OfflineController, OfflineState>(OfflineController.new);
