import '../../../core/network/paginated.dart';
import 'product.dart';
import 'product_variant.dart';

abstract class ProductRepository {
  Future<Paginated<Product>> list(ProductFilter filter, {int page = 1});
  Future<Product> get(int id);
  Future<Product> create(ProductInput input);
  Future<Product> update(int id, ProductInput input);
  Future<void> delete(int id);

  Future<ProductVariant> createVariant(int productId, VariantInput input);
  Future<ProductVariant> updateVariant(
    int productId,
    int variantId,
    VariantInput input,
  );
  Future<void> deleteVariant(int productId, int variantId);
}
