import '../../../core/network/paginated.dart';
import 'product.dart';

abstract class ProductRepository {
  Future<Paginated<Product>> list(ProductFilter filter, {int page = 1});
  Future<Product> get(int id);
  Future<Product> create(ProductInput input);
  Future<Product> update(int id, ProductInput input);
  Future<void> delete(int id);
}
