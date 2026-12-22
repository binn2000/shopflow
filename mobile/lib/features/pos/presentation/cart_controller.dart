import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/network/dio_client.dart';
import '../../../core/utils/uuid.dart';
import '../../auth/presentation/auth_controller.dart';
import '../../customers/domain/customer.dart';
import '../../offline/presentation/offline_providers.dart';
import '../../products/domain/product_variant.dart';
import '../../products/presentation/products_controller.dart';
import '../data/pos_repository.dart';
import '../domain/cart.dart';
import '../domain/pricing.dart';

final posRepositoryProvider = Provider<PosRepository>(
  (ref) => PosRepository(ref.watch(dioProvider)),
);

/// The till's rules. The last answer is kept on the device so a till that starts offline still knows them
/// (limit of 72 h / 200 sales, who may discount freely — ADR-035).
final posConfigProvider = FutureProvider<PosConfig>((ref) async {
  final store = await ref.watch(offlineStoreProvider.future);
  try {
    final config = await ref.watch(posRepositoryProvider).config();
    await store.putSetting('pos_config', config.toJson());
    return config;
  } on ApiException catch (e) {
    final cached = e.statusCode == null
        ? await store.setting('pos_config')
        : null;
    if (cached == null) rethrow;
    return PosConfig.fromJson(cached);
  }
});

final cartControllerProvider = NotifierProvider<CartController, Cart>(
  CartController.new,
);

/// Discounts above the cashier limit without a valid manager approval.
final cartNeedsApprovalProvider = Provider<bool>((ref) {
  final cart = ref.watch(cartControllerProvider);
  final config = ref.watch(posConfigProvider).valueOrNull ?? const PosConfig();
  if (config.canOverrideDiscount) return false;
  if (cart.approval != null && !cart.approval!.isExpired) return false;
  return cart.exceedsDiscountLimit(config.cashierMaxDiscountPercent);
});

/// In-memory sale being built at the till (lost when the app is killed —
/// offline persistence comes with TASK-029).
class CartController extends Notifier<Cart> {
  @override
  Cart build() {
    final stores = ref.watch(authControllerProvider).valueOrNull?.stores ?? [];
    return Cart(
      saleKey: uuidV4(),
      storeId: stores.isEmpty ? null : stores.first.id,
    );
  }

  /// Switching store empties the cart (prices/stock are per store context).
  void setStore(int storeId) {
    if (storeId == state.storeId) return;
    state = Cart(saleKey: uuidV4(), storeId: storeId);
  }

  /// Scanning the same variant again adds one more.
  void add(VariantLookup hit, {int quantity = 1}) {
    final i = state.lines.indexWhere((l) => l.variantId == hit.variant.id);
    if (i >= 0) {
      setQuantity(hit.variant.id, state.lines[i].quantity + quantity);
      return;
    }
    _changeSale(
      state.copyWith(
        lines: [
          ...state.lines,
          CartLine.fromLookup(hit, quantity: quantity),
        ],
      ),
    );
  }

  /// 0 or less removes the line.
  void setQuantity(int variantId, int quantity) {
    if (quantity <= 0) {
      remove(variantId);
      return;
    }
    _changeSale(
      state.copyWith(
        lines: [
          for (final l in state.lines)
            l.variantId == variantId ? l.copyWith(quantity: quantity) : l,
        ],
      ),
    );
  }

  void remove(int variantId) => _changeSale(
    state.copyWith(
      lines: state.lines.where((l) => l.variantId != variantId).toList(),
    ),
  );

  void setLineDiscount(int variantId, Discount? discount) => _changeSale(
    state.copyWith(
      lines: [
        for (final l in state.lines)
          l.variantId == variantId
              ? l.copyWith(discount: discount, clearDiscount: discount == null)
              : l,
      ],
    ),
  );

  void setOrderDiscount(Discount? discount) => _changeSale(
    state.copyWith(
      orderDiscount: discount,
      clearOrderDiscount: discount == null,
    ),
  );

  void setCustomer(Customer? customer) => state = state.copyWith(
    customer: customer,
    clearCustomer: customer == null,
  );

  void attachApproval(DiscountApprovalGrant grant) =>
      state = state.copyWith(approval: grant);

  /// Reloads the current price and VAT of every line (after the server reported
  /// the prices changed). Quantities and discounts stay; a manager approval is
  /// dropped because the cart changed. Throws if a line can no longer be sold.
  Future<void> refreshPrices() async {
    final products = ref.read(productRepositoryProvider);
    final lines = <CartLine>[];
    for (final l in state.lines) {
      final hit = await products.lookupByCode(l.sku);
      lines.add(l.copyWith(unitPrice: hit.variant.price, vatRate: hit.vatRate));
    }
    _changeSale(state.copyWith(lines: lines));
  }

  /// Starts a new sale (also after a successful checkout): new sale key.
  void clear() => state = Cart(saleKey: uuidV4(), storeId: state.storeId);

  /// A manager approval covers exactly the lines/discounts it was given for
  /// (ADR-020), so any change to them drops it.
  void _changeSale(Cart next) => state = next.copyWith(clearApproval: true);
}
