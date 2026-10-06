import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../../../core/network/paginated.dart';
import '../data/product_remote_data_source.dart';
import '../data/product_repository_impl.dart';
import '../domain/product.dart';
import '../domain/product_repository.dart';
import '../domain/product_variant.dart';

final productRepositoryProvider = Provider<ProductRepository>(
  (ref) =>
      ProductRepositoryImpl(ProductRemoteDataSource(ref.watch(dioProvider))),
);

/// Loaded product list with pagination ("load more").
class ProductListState {
  const ProductListState({
    required this.items,
    required this.page,
    required this.hasMore,
    this.filter = const ProductFilter(),
  });
  final List<Product> items;
  final int page;
  final bool hasMore;
  final ProductFilter filter;
}

final productsControllerProvider =
    AsyncNotifierProvider<ProductsController, ProductListState>(
      ProductsController.new,
    );

class ProductsController extends AsyncNotifier<ProductListState> {
  ProductRepository get _repo => ref.read(productRepositoryProvider);
  ProductFilter _filter = const ProductFilter();
  bool _loadingMore = false;

  @override
  Future<ProductListState> build() => _loadFirst();

  Future<ProductListState> _loadFirst() async =>
      _toState(await _repo.list(_filter), const []);

  ProductListState _toState(Paginated<Product> page, List<Product> previous) =>
      ProductListState(
        items: [...previous, ...page.items],
        page: page.currentPage,
        hasMore: page.hasMore,
        filter: _filter,
      );

  Future<void> refresh() async {
    state = const AsyncLoading<ProductListState>().copyWithPrevious(state);
    state = await AsyncValue.guard(_loadFirst);
  }

  Future<void> setFilter({String? query, int? categoryId}) async {
    _filter = ProductFilter(query: query, categoryId: categoryId);
    await refresh();
  }

  Future<void> loadMore() async {
    final current = state.valueOrNull;
    if (current == null || !current.hasMore || _loadingMore) return;
    _loadingMore = true;
    try {
      final next = await _repo.list(_filter, page: current.page + 1);
      state = AsyncData(_toState(next, current.items));
    } finally {
      _loadingMore = false;
    }
  }

  /// Mutations throw ApiException so the form can show validation messages.
  Future<Product> create(ProductInput input) async {
    final p = await _repo.create(input);
    await refresh();
    return p;
  }

  Future<Product> save(int id, ProductInput input) async {
    final p = await _repo.update(id, input);
    await refresh();
    return p;
  }

  Future<void> delete(int id) async {
    await _repo.delete(id);
    await refresh();
  }
}

/// Single product for the edit screen (deep links / refresh).
final productProvider = FutureProvider.autoDispose.family<Product, int>(
  (ref, id) => ref.watch(productRepositoryProvider).get(id),
);

/// Variant mutations for one product. After each change the product detail
/// and the list are refreshed (default variant may change the list price).
final productVariantsControllerProvider = Provider.autoDispose
    .family<ProductVariantsController, int>(
      (ref, productId) => ProductVariantsController(ref, productId),
    );

class ProductVariantsController {
  ProductVariantsController(this._ref, this.productId);
  final Ref _ref;
  final int productId;

  ProductRepository get _repo => _ref.read(productRepositoryProvider);

  /// Throws ApiException (validation / 409) for the dialog to display.
  Future<void> create(VariantInput input) =>
      _after(_repo.createVariant(productId, input));

  Future<void> update(int variantId, VariantInput input) =>
      _after(_repo.updateVariant(productId, variantId, input));

  Future<void> delete(int variantId) =>
      _after(_repo.deleteVariant(productId, variantId));

  Future<void> _after(Future<Object?> op) async {
    await op;
    _ref.invalidate(productProvider(productId));
    await _ref.read(productsControllerProvider.notifier).refresh();
  }
}
