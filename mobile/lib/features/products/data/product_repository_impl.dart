import '../../../core/network/paginated.dart';
import '../domain/product.dart';
import '../domain/product_repository.dart';
import 'product_remote_data_source.dart';

class ProductRepositoryImpl implements ProductRepository {
  const ProductRepositoryImpl(this._remote);
  final ProductRemoteDataSource _remote;

  @override
  Future<Paginated<Product>> list(ProductFilter filter, {int page = 1}) async {
    final q = filter.query?.trim();
    final data = await _remote.list({
      'page': page,
      'per_page': 50,
      if (q != null && q.isNotEmpty) 'q': q,
      if (filter.categoryId != null) 'category_id': filter.categoryId,
    });
    return Paginated.fromJson(data, Product.fromJson);
  }

  @override
  Future<Product> get(int id) async => Product.fromJson(await _remote.get(id));

  @override
  Future<Product> create(ProductInput input) async =>
      Product.fromJson(await _remote.create(input.toJson()));

  @override
  Future<Product> update(int id, ProductInput input) async =>
      Product.fromJson(await _remote.update(id, input.toJson()));

  @override
  Future<void> delete(int id) => _remote.delete(id);
}
