import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/products/domain/brand.dart';
import 'package:mobile/features/products/domain/category.dart';
import 'package:mobile/features/products/domain/product.dart';
import 'package:mobile/features/products/domain/product_repository.dart';
import 'package:mobile/features/products/domain/product_variant.dart';
import 'package:mobile/features/products/domain/unit.dart';
import 'package:mobile/features/products/presentation/brands_controller.dart';
import 'package:mobile/features/products/presentation/categories_controller.dart';
import 'package:mobile/features/products/presentation/product_form_page.dart';
import 'package:mobile/features/products/presentation/products_controller.dart';
import 'package:mobile/features/products/presentation/products_page.dart';
import 'package:mobile/features/products/presentation/units_controller.dart';

import '../auth/fakes.dart';
import 'catalog_test.dart' show FakeCatalogRepository;
import 'package:mobile/l10n/app_localizations.dart';

class FakeProductRepository implements ProductRepository {
  FakeProductRepository([List<Product>? items]) : items = items ?? [];
  List<Product> items;
  ProductFilter? lastFilter;
  ProductInput? lastInput;
  int listCalls = 0;
  int perPage = 50;

  @override
  Future<Paginated<Product>> list(ProductFilter filter, {int page = 1}) async {
    listCalls++;
    lastFilter = filter;
    final q = filter.query?.toLowerCase() ?? '';
    final all = items
        .where(
          (p) =>
              (p.name.toLowerCase().contains(q) ||
                  p.sku.toLowerCase().contains(q)) &&
              (filter.categoryId == null ||
                  p.category?.id == filter.categoryId),
        )
        .toList();
    final start = (page - 1) * perPage;
    final slice = all.skip(start).take(perPage).toList();
    final last = all.isEmpty ? 1 : ((all.length - 1) ~/ perPage) + 1;
    return Paginated(
      items: slice,
      currentPage: page,
      perPage: perPage,
      total: all.length,
      lastPage: last,
    );
  }

  /// productId -> variants (detail endpoint).
  final Map<int, List<ProductVariant>> variants = {};
  int _nextVariantId = 500;

  List<ProductVariant> _variantsOf(Product p) =>
      variants[p.id] ??
      [
        ProductVariant(
          id: p.id * 10,
          name: 'Default',
          sku: p.sku,
          price: p.price,
          isDefault: true,
        ),
      ];

  Product _withVariants(Product p) {
    final vs = _variantsOf(p);
    final d = vs.firstWhere((v) => v.isDefault);
    return Product(
      id: p.id,
      name: p.name,
      sku: d.sku,
      price: d.price,
      costPrice: p.costPrice,
      category: p.category,
      variantsCount: vs.length,
      variants: vs,
    );
  }

  @override
  Future<Product> get(int id) async =>
      _withVariants(items.firstWhere((p) => p.id == id));

  @override
  Future<ProductVariant> createVariant(
    int productId,
    VariantInput input,
  ) async {
    final p = items.firstWhere((x) => x.id == productId);
    final vs = _variantsOf(p);
    if (vs.any((v) => v.sku == input.sku)) {
      throw const ApiException(
        message: 'The given data was invalid.',
        statusCode: 422,
        errors: {
          'sku': ['The sku has already been taken.'],
        },
      );
    }
    final v = ProductVariant(
      id: _nextVariantId++,
      name: input.name!,
      sku: input.sku!,
      price: input.price!,
    );
    variants[productId] = [...vs, v];
    return v;
  }

  @override
  Future<ProductVariant> updateVariant(
    int productId,
    int variantId,
    VariantInput input,
  ) async {
    final p = items.firstWhere((x) => x.id == productId);
    final vs = _variantsOf(p);
    final makeDefault = input.isDefault == true;
    final updated = [
      for (final v in vs)
        if (v.id == variantId)
          ProductVariant(
            id: v.id,
            name: input.name ?? v.name,
            sku: input.sku ?? v.sku,
            price: input.price ?? v.price,
            isDefault: makeDefault || v.isDefault,
            isActive: input.isActive ?? v.isActive,
          )
        else
          ProductVariant(
            id: v.id,
            name: v.name,
            sku: v.sku,
            price: v.price,
            isDefault: makeDefault ? false : v.isDefault,
            isActive: v.isActive,
          ),
    ];
    variants[productId] = updated;
    return updated.firstWhere((v) => v.id == variantId);
  }

  @override
  Future<VariantLookup> lookupByCode(String code) async =>
      throw const ApiException(message: 'Resource not found.', statusCode: 404);

  @override
  Future<void> deleteVariant(int productId, int variantId) async {
    final p = items.firstWhere((x) => x.id == productId);
    final vs = _variantsOf(p);
    if (vs.firstWhere((v) => v.id == variantId).isDefault) {
      throw const ApiException(
        message: 'The default variant cannot be deleted.',
        statusCode: 409,
      );
    }
    variants[productId] = vs.where((v) => v.id != variantId).toList();
  }

  @override
  Future<Product> create(ProductInput input) async {
    lastInput = input;
    if (items.any((p) => p.sku == input.sku)) {
      throw const ApiException(
        message: 'The given data was invalid.',
        statusCode: 422,
        errors: {
          'sku': ['The sku has already been taken.'],
        },
      );
    }
    final p = Product(
      id: 100 + items.length,
      name: input.name,
      sku: input.sku,
      price: input.price,
    );
    items = [...items, p];
    return p;
  }

  @override
  Future<Product> update(int id, ProductInput input) async {
    lastInput = input;
    final p = Product(
      id: id,
      name: input.name,
      sku: input.sku,
      price: input.price,
    );
    items = [for (final x in items) x.id == id ? p : x];
    return p;
  }

  @override
  Future<void> delete(int id) async =>
      items = items.where((p) => p.id != id).toList();
}

const _beverages = LookupRef(id: 1, name: 'Beverages');
const _coke = Product(
  id: 1,
  name: 'Coca-Cola 330ml',
  sku: 'COKE-330',
  price: 12000,
  costPrice: 9000,
  category: _beverages,
);
const _milk = Product(id: 2, name: 'Fresh Milk', sku: 'MILK-180', price: 8000);

const _all = {
  'products.view',
  'products.create',
  'products.update',
  'products.delete',
};

Future<FakeProductRepository> _pumpApp(
  WidgetTester tester, {
  List<Product>? products,
  Set<String> permissions = _all,
  String initialLocation = '/products',
}) async {
  final repo = FakeProductRepository(products);
  final router = GoRouter(
    initialLocation: initialLocation,
    routes: [
      GoRoute(
        path: '/products',
        builder: (_, _) => const ProductsPage(),
        routes: [
          GoRoute(path: 'new', builder: (_, _) => const ProductFormPage()),
          GoRoute(
            path: ':id',
            builder: (_, s) => ProductFormPage(
              productId: int.parse(s.pathParameters['id']!),
              initial: s.extra is Product ? s.extra! as Product : null,
            ),
          ),
        ],
      ),
    ],
  );
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        productRepositoryProvider.overrideWithValue(repo),
        categoryRepositoryProvider.overrideWithValue(
          FakeCatalogRepository<Category>(
            (id, n, a) => Category(id: id, name: n, isActive: a),
            [const Category(id: 1, name: 'Beverages')],
          ),
        ),
        brandRepositoryProvider.overrideWithValue(
          FakeCatalogRepository<Brand>(
            (id, n, a) => Brand(id: id, name: n, isActive: a),
            [const Brand(id: 7, name: 'Coca-Cola')],
          ),
        ),
        unitRepositoryProvider.overrideWithValue(
          FakeCatalogRepository<Unit>(
            (id, n, a) => Unit(id: id, name: n, isActive: a),
            [const Unit(id: 3, name: 'Can')],
          ),
        ),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: User(
              id: 1,
              name: 'U',
              email: 'u@shopflow.test',
              permissions: permissions,
            ),
          ),
        ),
      ],
      child: MaterialApp.router(
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        routerConfig: router,
      ),
    ),
  );
  await tester.pumpAndSettle();
  return repo;
}

void main() {
  test('Product.fromJson parses integer VND and lookups', () {
    final p = Product.fromJson({
      'id': 1,
      'name': 'Coke',
      'sku': 'C-1',
      'description': null,
      'price': 12000,
      'cost_price': null,
      'track_inventory': true,
      'is_active': true,
      'category': {'id': 1, 'name': 'Beverages'},
      'brand': null,
      'unit': {'id': 3, 'name': 'Can'},
    });
    expect(p.price, 12000);
    expect(p.costPrice, isNull);
    expect(p.category!.name, 'Beverages');
    expect(p.brand, isNull);
  });

  test('Product.fromJson parses variants and default variant id', () {
    final p = Product.fromJson({
      'id': 1,
      'name': 'Coke',
      'sku': 'COKE-330',
      'price': 12000,
      'cost_price': null,
      'default_variant_id': 10,
      'variants': [
        {
          'id': 10,
          'name': 'Can',
          'sku': 'COKE-330',
          'price': 12000,
          'is_default': true,
        },
        {
          'id': 11,
          'name': 'Bottle',
          'sku': 'COKE-1500',
          'price': 22000,
          'is_default': false,
          'is_active': false,
        },
      ],
    });
    expect(p.variantsCount, 2);
    expect(p.defaultVariantId, 10);
    expect(p.variants[1].isActive, isFalse);
  });

  test('blank barcodes are sent as null (clears the barcode)', () {
    expect(
      const ProductInput(
        name: 'A',
        sku: 'A',
        price: 1,
        barcode: ' ',
      ).toJson()['barcode'],
      isNull,
    );
    expect(const VariantInput(barcode: '').toJson(), {'barcode': null});
    expect(const VariantInput(barcode: ' X1 ').toJson(), {'barcode': 'X1'});
  });

  test('VariantLookup parses the lookup response', () {
    final l = VariantLookup.fromJson({
      'id': 10,
      'product_id': 1,
      'name': 'Can 330ml',
      'sku': 'COKE-330',
      'barcode': '8930000000019',
      'price': 12000,
      'cost_price': 9000,
      'is_default': true,
      'is_active': true,
      'sort_order': 0,
      'product': {
        'id': 1,
        'name': 'Coca-Cola',
        'track_inventory': true,
        'unit': {'id': 2, 'name': 'Can'},
        'category': null,
      },
    });
    expect(l.variant.barcode, '8930000000019');
    expect(l.variant.price, 12000);
    expect(l.productName, 'Coca-Cola');
    expect(l.unitName, 'Can');
  });

  test('VariantInput sends only provided fields and can clear cost', () {
    expect(const VariantInput(price: 1000).toJson(), {'price': 1000});
    expect(const VariantInput(clearCostPrice: true).toJson(), {
      'cost_price': null,
    });
  });

  test('ProductInput sends explicit nulls so lookups can be cleared', () {
    final json = const ProductInput(
      name: ' Coke ',
      sku: ' C-1 ',
      price: 12000,
      description: ' ',
    ).toJson();
    expect(json['name'], 'Coke');
    expect(json['sku'], 'C-1');
    expect(json['description'], isNull);
    expect(json.containsKey('category_id'), isTrue);
    expect(json['category_id'], isNull);
  });

  testWidgets('lists products with formatted VND prices', (tester) async {
    await _pumpApp(tester, products: [_coke, _milk]);
    expect(find.text('Coca-Cola 330ml'), findsOneWidget);
    expect(find.text('12.000 ₫'), findsOneWidget);
    expect(find.text('COKE-330 · Beverages'), findsOneWidget);
  });

  testWidgets('empty state', (tester) async {
    await _pumpApp(tester);
    expect(find.text('No products found'), findsOneWidget);
  });

  testWidgets('category chip and search filter the list', (tester) async {
    final repo = await _pumpApp(tester, products: [_coke, _milk]);

    await tester.tap(find.widgetWithText(ChoiceChip, 'Beverages'));
    await tester.pumpAndSettle();
    expect(repo.lastFilter!.categoryId, 1);
    expect(find.text('Fresh Milk'), findsNothing);

    await tester.tap(find.widgetWithText(ChoiceChip, 'All'));
    await tester.enterText(find.byKey(const Key('product-search')), 'milk');
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();
    expect(repo.lastFilter!.query, 'milk');
    expect(find.text('Fresh Milk'), findsOneWidget);
    expect(find.text('Coca-Cola 330ml'), findsNothing);
  });

  testWidgets('loads the next page when scrolling', (tester) async {
    final many = [
      for (var i = 0; i < 30; i++)
        Product(id: i + 1, name: 'Item ${i + 1}', sku: 'S-$i', price: 1000),
    ];
    final repo = FakeProductRepository(many)..perPage = 20;
    // Re-pump with smaller pages.
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          productRepositoryProvider.overrideWithValue(repo),
          categoryRepositoryProvider.overrideWithValue(
            FakeCatalogRepository<Category>(
              (id, n, a) => Category(id: id, name: n),
            ),
          ),
          authRepositoryProvider.overrideWithValue(FakeAuthRepository()),
        ],
        child: MaterialApp(
          localizationsDelegates: AppLocalizations.localizationsDelegates,
          supportedLocales: AppLocalizations.supportedLocales,
          home: ProductsPage(),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(repo.listCalls, 1);

    await tester.drag(find.byType(ListView).last, const Offset(0, -3000));
    await tester.pumpAndSettle();
    expect(repo.listCalls, 2);
    await tester.scrollUntilVisible(
      find.text('Item 30'),
      300,
      scrollable: find.byType(Scrollable).last,
    );
    expect(find.text('Item 30'), findsOneWidget);
  });

  testWidgets('view-only user cannot create', (tester) async {
    await _pumpApp(tester, products: [_coke], permissions: {'products.view'});
    expect(find.byTooltip('New product'), findsNothing);

    await tester.tap(find.text('Coca-Cola 330ml'));
    await tester.pumpAndSettle();
    expect(find.text('Save'), findsNothing);
    expect(find.byTooltip('Delete'), findsNothing);
  });

  testWidgets('create: client validation, API error, then success', (
    tester,
  ) async {
    final repo = await _pumpApp(tester, products: [_coke]);
    await tester.tap(find.byTooltip('New product'));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(find.text('Name is required'), findsOneWidget);
    expect(find.text('Price is required'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('product-name')), 'Coke 2');
    await tester.enterText(find.byKey(const Key('product-sku')), 'COKE-330');
    await tester.enterText(find.byKey(const Key('product-price')), '15000');
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(find.text('The sku has already been taken.'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('product-sku')), 'COKE-2');
    await tester.enterText(
      find.byKey(const Key('product-barcode')),
      ' 8930000000019 ',
    );
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(repo.lastInput!.price, 15000);
    expect(repo.lastInput!.toJson()['barcode'], '8930000000019');
    expect(find.text('Coke 2'), findsOneWidget); // back on the list
    expect(find.text('15.000 ₫'), findsOneWidget);
  });

  testWidgets('price field accepts digits only', (tester) async {
    await _pumpApp(tester, initialLocation: '/products/new');
    await tester.enterText(find.byKey(const Key('product-price')), '12.5a0');
    expect(find.text('1250'), findsOneWidget);
  });

  testWidgets('edit is prefilled and saves', (tester) async {
    final repo = await _pumpApp(tester, products: [_coke]);
    await tester.tap(find.text('Coca-Cola 330ml'));
    await tester.pumpAndSettle();

    expect(find.text('Edit product'), findsOneWidget);
    expect(find.text('COKE-330'), findsOneWidget);
    expect(find.text('9000'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('product-price')), '13000');
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(repo.lastInput!.price, 13000);
    expect(repo.lastInput!.categoryId, 1);
    expect(repo.lastInput!.costPrice, 9000);
    expect(find.text('13.000 ₫'), findsOneWidget);
  });

  testWidgets('deep link loads the product by id', (tester) async {
    await _pumpApp(tester, products: [_coke], initialLocation: '/products/1');
    expect(find.text('Edit product'), findsOneWidget);
    expect(find.text('Coca-Cola 330ml'), findsOneWidget);
  });

  testWidgets('delete from edit page', (tester) async {
    final repo = await _pumpApp(tester, products: [_coke]);
    await tester.tap(find.text('Coca-Cola 330ml'));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Delete'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Delete'));
    await tester.pumpAndSettle();

    expect(repo.items, isEmpty);
    expect(find.text('No products found'), findsOneWidget);
  });

  group('variants on the edit page', () {
    Future<FakeProductRepository> openEdit(WidgetTester tester) async {
      final repo = await _pumpApp(tester, products: [_coke]);
      await tester.tap(find.text('Coca-Cola 330ml'));
      await tester.pumpAndSettle();
      await tester.scrollUntilVisible(
        find.text('Variants'),
        300,
        scrollable: find.byType(Scrollable).first,
      );
      await tester.pumpAndSettle();
      return repo;
    }

    testWidgets('lists the default variant without a delete button', (
      tester,
    ) async {
      await openEdit(tester);
      expect(find.text('COKE-330 · Default'), findsOneWidget);
      expect(find.byTooltip('Delete variant'), findsNothing);
    });

    testWidgets('add a variant; duplicate SKU error shown in dialog', (
      tester,
    ) async {
      final repo = await openEdit(tester);

      await tester.tap(find.text('Add variant'));
      await tester.pumpAndSettle();
      await tester.enterText(find.byKey(const Key('variant-name')), 'Bottle');
      await tester.enterText(find.byKey(const Key('variant-sku')), 'COKE-330');
      await tester.enterText(find.byKey(const Key('variant-price')), '22000');
      await tester.tap(find.widgetWithText(FilledButton, 'Save').last);
      await tester.pumpAndSettle();
      expect(find.text('The sku has already been taken.'), findsOneWidget);

      await tester.enterText(find.byKey(const Key('variant-sku')), 'COKE-1500');
      await tester.tap(find.widgetWithText(FilledButton, 'Save').last);
      await tester.pumpAndSettle();
      expect(find.byType(AlertDialog), findsNothing);
      expect(repo.variants[1]!.length, 2);
      expect(find.text('COKE-1500'), findsOneWidget);
      expect(find.text('22.000 ₫'), findsOneWidget);
    });

    testWidgets('make another variant default and delete the old one', (
      tester,
    ) async {
      final repo = await openEdit(tester);
      await repo.createVariant(
        1,
        const VariantInput(name: 'Bottle', sku: 'COKE-1500', price: 22000),
      );
      // Re-open to load the new variant.
      await tester.pageBack();
      await tester.pumpAndSettle();
      await tester.tap(find.text('Coca-Cola 330ml'));
      await tester.pumpAndSettle();
      final bottle = find.byKey(const ValueKey('variant-500'));
      await tester.scrollUntilVisible(
        bottle,
        300,
        scrollable: find.byType(Scrollable).first,
      );
      await tester.ensureVisible(bottle);
      await tester.drag(find.byType(Scrollable).first, const Offset(0, -200));
      await tester.pumpAndSettle();

      await tester.tap(bottle);
      await tester.pumpAndSettle();
      final defaultSwitch = find.widgetWithText(
        SwitchListTile,
        'Default variant',
      );
      await tester.tap(defaultSwitch);
      await tester.tap(find.widgetWithText(FilledButton, 'Save').last);
      await tester.pumpAndSettle();
      expect(find.text('COKE-1500 · Default'), findsOneWidget);

      final deleteOld = find.byTooltip('Delete variant');
      await tester.ensureVisible(deleteOld);
      await tester.drag(find.byType(Scrollable).first, const Offset(0, -200));
      await tester.pumpAndSettle();
      await tester.tap(deleteOld);
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(FilledButton, 'Delete'));
      await tester.pumpAndSettle();
      expect(repo.variants[1]!.map((v) => v.sku), ['COKE-1500']);
    });

    testWidgets('view-only users cannot change variants', (tester) async {
      await _pumpApp(tester, products: [_coke], permissions: {'products.view'});
      await tester.tap(find.text('Coca-Cola 330ml'));
      await tester.pumpAndSettle();
      expect(find.text('Add variant'), findsNothing);
    });
  });
}
