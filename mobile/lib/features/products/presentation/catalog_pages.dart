import 'package:flutter/material.dart';

import '../domain/brand.dart';
import '../domain/category.dart';
import 'brands_controller.dart';
import 'catalog_list_page.dart';
import 'categories_controller.dart';

class CategoriesPage extends StatelessWidget {
  const CategoriesPage({super.key});

  @override
  Widget build(BuildContext context) => CatalogListPage<Category>(
    title: 'Categories',
    entityLabel: 'category',
    emptyIcon: Icons.category_outlined,
    provider: categoriesControllerProvider,
  );
}

class BrandsPage extends StatelessWidget {
  const BrandsPage({super.key});

  @override
  Widget build(BuildContext context) => CatalogListPage<Brand>(
    title: 'Brands',
    entityLabel: 'brand',
    emptyIcon: Icons.sell_outlined,
    provider: brandsControllerProvider,
  );
}
