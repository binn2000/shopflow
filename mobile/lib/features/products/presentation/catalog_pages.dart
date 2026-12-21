import 'package:flutter/material.dart';

import '../domain/brand.dart';
import '../domain/category.dart';
import '../domain/unit.dart';
import 'brands_controller.dart';
import 'catalog_list_page.dart';
import 'categories_controller.dart';
import 'units_controller.dart';

class CategoriesPage extends StatelessWidget {
  const CategoriesPage({super.key});

  @override
  Widget build(BuildContext context) => CatalogListPage<Category>(
    kind: CatalogKind.category,
    emptyIcon: Icons.category_outlined,
    provider: categoriesControllerProvider,
  );
}

class BrandsPage extends StatelessWidget {
  const BrandsPage({super.key});

  @override
  Widget build(BuildContext context) => CatalogListPage<Brand>(
    kind: CatalogKind.brand,
    emptyIcon: Icons.sell_outlined,
    provider: brandsControllerProvider,
  );
}

class UnitsPage extends StatelessWidget {
  const UnitsPage({super.key});

  @override
  Widget build(BuildContext context) => CatalogListPage<Unit>(
    kind: CatalogKind.unit,
    emptyIcon: Icons.straighten,
    provider: unitsControllerProvider,
  );
}
