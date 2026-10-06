import '../../../core/network/paginated.dart';
import 'category.dart';

abstract class CategoryRepository {
  Future<Paginated<Category>> list({String? query, int page = 1});
  Future<Category> create(CategoryInput input);
  Future<Category> update(int id, CategoryInput input);
  Future<void> delete(int id);
}
