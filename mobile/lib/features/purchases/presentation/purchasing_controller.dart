import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../../../core/network/paged_list.dart';
import '../../../core/network/paginated.dart';
import '../../auth/presentation/auth_controller.dart';
import '../../inventory/presentation/inventory_controller.dart';
import '../data/purchasing_repository_impl.dart';
import '../domain/payables.dart';
import '../domain/purchase_order.dart';
import '../domain/purchasing_repository.dart';
import '../domain/supplier.dart';

typedef PurchaseOrderListKey = ({int storeId, bool open});
typedef PurchaseOrderKey = ({int storeId, int id});

final purchasingRepositoryProvider = Provider<PurchasingRepository>(
  (ref) => PurchasingRepositoryImpl(ref.watch(dioProvider)),
);

final suppliersControllerProvider =
    AsyncNotifierProvider<SuppliersController, List<Supplier>>(
      SuppliersController.new,
    );

class SuppliersController extends AsyncNotifier<List<Supplier>> {
  PurchasingRepository get _repo => ref.read(purchasingRepositoryProvider);
  String? _query;

  @override
  Future<List<Supplier>> build() => _load();

  Future<List<Supplier>> _load() async =>
      (await _repo.suppliers(query: _query)).items;

  Future<void> search(String query) async {
    _query = query;
    await refresh();
  }

  Future<void> refresh() async {
    state = const AsyncLoading<List<Supplier>>().copyWithPrevious(state);
    state = await AsyncValue.guard(_load);
  }

  /// Mutations throw ApiException so the form can show field errors.
  Future<Supplier> create(SupplierInput input) async {
    final s = await _repo.createSupplier(input);
    await refresh();
    ref.invalidate(activeSuppliersProvider);
    return s;
  }

  Future<Supplier> save(int id, SupplierInput input) async {
    final s = await _repo.updateSupplier(id, input);
    await refresh();
    ref.invalidate(activeSuppliersProvider);
    return s;
  }

  Future<void> delete(int id) async {
    await _repo.deleteSupplier(id);
    await refresh();
    ref.invalidate(activeSuppliersProvider);
  }
}

/// Supplier choices for a new purchase order.
final activeSuppliersProvider = FutureProvider.autoDispose<List<Supplier>>(
  (ref) async =>
      (await ref.watch(purchasingRepositoryProvider).suppliers(active: true))
          .items,
);

/// The receiving store the purchasing screens act for.
final purchaseStoreProvider = StateProvider<int?>((ref) {
  final stores = ref.watch(authControllerProvider).valueOrNull?.stores ?? [];
  return stores.isEmpty ? null : stores.first.id;
});

final purchaseOrderListProvider = AsyncNotifierProvider.autoDispose
    .family<
      PurchaseOrderListNotifier,
      PagedList<PurchaseOrder>,
      PurchaseOrderListKey
    >(PurchaseOrderListNotifier.new);

class PurchaseOrderListNotifier
    extends
        AutoDisposeFamilyAsyncNotifier<
          PagedList<PurchaseOrder>,
          PurchaseOrderListKey
        >
    with PagedLoading<PurchaseOrder> {
  @override
  Future<PagedList<PurchaseOrder>> build(PurchaseOrderListKey arg) =>
      loadFirstPage();

  @override
  Future<Paginated<PurchaseOrder>> fetchPage(int page) => ref
      .read(purchasingRepositoryProvider)
      .purchaseOrders(arg.storeId, open: arg.open, page: page);
}

final purchaseOrderDetailProvider = FutureProvider.autoDispose
    .family<PurchaseOrder, PurchaseOrderKey>(
      (ref, key) => ref
          .watch(purchasingRepositoryProvider)
          .purchaseOrder(key.storeId, key.id),
    );

/// Mutations; afterwards lists, details and stock are refreshed.
final purchaseOrderActionsProvider = Provider<PurchaseOrderActions>(
  PurchaseOrderActions.new,
);

class PurchaseOrderActions {
  PurchaseOrderActions(this._ref);
  final Ref _ref;

  PurchasingRepository get _repo => _ref.read(purchasingRepositoryProvider);

  Future<PurchaseOrder> create(
    int storeId, {
    required int supplierId,
    required List<PurchaseLineInput> lines,
    String? expectedAt,
    String? note,
  }) => _after(
    _repo.createPurchaseOrder(
      storeId,
      supplierId: supplierId,
      lines: lines,
      expectedAt: expectedAt,
      note: note,
    ),
  );

  Future<PurchaseOrder> update(
    int storeId,
    int id, {
    required int supplierId,
    required List<PurchaseLineInput> lines,
    String? expectedAt,
    String? note,
  }) => _after(
    _repo.updatePurchaseOrder(
      storeId,
      id,
      supplierId: supplierId,
      lines: lines,
      expectedAt: expectedAt,
      note: note,
    ),
  );

  Future<PurchaseOrder> place(int storeId, int id) =>
      _after(_repo.place(storeId, id));

  Future<PurchaseOrder> receive(
    int storeId,
    int id,
    List<ReceiveLineInput> lines, {
    String? note,
  }) => _after(_repo.receive(storeId, id, lines, note: note), stock: true);

  Future<PurchaseOrder> cancel(int storeId, int id, String reason) =>
      _after(_repo.cancel(storeId, id, reason));

  Future<PurchaseOrder> close(int storeId, int id, String reason) =>
      _after(_repo.close(storeId, id, reason));

  /// Goods leave the store: stock, the order and what is owed all change.
  Future<SupplierReturn> returnGoods(
    int storeId,
    int id,
    List<SupplierReturnLine> lines,
    String reason,
  ) async {
    final result = await _repo.returnToSupplier(storeId, id, lines, reason);
    _ref.invalidate(purchaseOrderListProvider);
    _ref.invalidate(purchaseOrderDetailProvider);
    _ref.invalidate(stockLedgerProvider);
    _ref.invalidate(stockControllerProvider);
    _ref.invalidate(payablesOverviewProvider);
    _ref.invalidate(supplierAccountProvider);
    return result;
  }

  Future<PurchaseOrder> _after(
    Future<PurchaseOrder> op, {
    bool stock = false,
  }) async {
    final po = await op;
    _ref.invalidate(purchaseOrderListProvider);
    _ref.invalidate(purchaseOrderDetailProvider);
    if (stock) {
      _ref.invalidate(stockLedgerProvider);
      _ref.invalidate(stockControllerProvider);
    }
    return po;
  }
}

/// Suppliers and what is owed to each (company-wide).
final payablesOverviewProvider = FutureProvider.autoDispose<PayablesOverview>(
  (ref) => ref.watch(purchasingRepositoryProvider).payables(),
);

final supplierAccountProvider = FutureProvider.autoDispose
    .family<SupplierAccount, int>(
      (ref, supplierId) =>
          ref.watch(purchasingRepositoryProvider).supplierAccount(supplierId),
    );

/// Records a payment and refreshes the accounts.
Future<void> paySupplier(
  WidgetRef ref,
  int supplierId,
  SupplierPaymentInput input,
) async {
  await ref.read(purchasingRepositoryProvider).paySupplier(supplierId, input);
  ref.invalidate(payablesOverviewProvider);
  ref.invalidate(supplierAccountProvider);
}

Future<void> updateSupplierPayment(
  WidgetRef ref,
  int supplierId,
  int paymentId,
  SupplierPaymentInput input,
) async {
  await ref
      .read(purchasingRepositoryProvider)
      .updateSupplierPayment(supplierId, paymentId, input);
  ref.invalidate(payablesOverviewProvider);
  ref.invalidate(supplierAccountProvider);
}

Future<void> voidSupplierPayment(
  WidgetRef ref,
  int supplierId,
  int paymentId,
  String reason,
) async {
  await ref
      .read(purchasingRepositoryProvider)
      .voidSupplierPayment(supplierId, paymentId, reason);
  ref.invalidate(payablesOverviewProvider);
  ref.invalidate(supplierAccountProvider);
}
