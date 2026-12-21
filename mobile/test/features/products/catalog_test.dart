import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/products/domain/brand.dart';
import 'package:mobile/features/products/domain/catalog.dart';
import 'package:mobile/features/products/domain/category.dart';
import 'package:mobile/features/products/presentation/brands_controller.dart';
import 'package:mobile/features/products/presentation/catalog_pages.dart';
import 'package:mobile/features/products/presentation/categories_controller.dart';

import '../auth/fakes.dart';
import 'package:mobile/l10n/app_localizations.dart';

/// In-memory catalog repository; [make] builds an item from (id, name, active).
class FakeCatalogRepository<T extends CatalogItem>
    implements CatalogRepository<T> {
  FakeCatalogRepository(this.make, [List<T>? items]) : items = items ?? [];
  final T Function(int id, String name, bool active) make;
  List<T> items;
  ApiException? listError;
  String? lastQuery;
  int _nextId = 100;

  @override
  Future<Paginated<T>> list({String? query, int page = 1}) async {
    lastQuery = query;
    if (listError != null) throw listError!;
    final filtered = items
        .where(
          (c) =>
              query == null ||
              c.name.toLowerCase().contains(query.toLowerCase()),
        )
        .toList();
    return Paginated(
      items: filtered,
      currentPage: 1,
      perPage: 100,
      total: filtered.length,
      lastPage: 1,
    );
  }

  @override
  Future<T> create(CatalogInput input) async {
    if (items.any((c) => c.name == input.name)) {
      throw const ApiException(
        message: 'The given data was invalid.',
        statusCode: 422,
        errors: {
          'name': ['The name has already been taken.'],
        },
      );
    }
    final c = make(_nextId++, input.name!, true);
    items = [...items, c];
    return c;
  }

  @override
  Future<T> update(int id, CatalogInput input) async {
    final c = make(id, input.name!, input.isActive!);
    items = [for (final x in items) x.id == id ? c : x];
    return c;
  }

  @override
  Future<void> delete(int id) async =>
      items = items.where((c) => c.id != id).toList();
}

Category _cat(int id, String name, [bool active = true]) =>
    Category(id: id, name: name, isActive: active);
Brand _brand(int id, String name, [bool active = true]) =>
    Brand(id: id, name: name, isActive: active);

const _all = {
  'products.view',
  'products.create',
  'products.update',
  'products.delete',
};

Widget _wrap(Widget page, List<Override> overrides, Set<String> permissions) =>
    ProviderScope(
      overrides: [
        ...overrides,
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
      child: MaterialApp(
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        home: page,
      ),
    );

Future<FakeCatalogRepository<Category>> _pumpCategories(
  WidgetTester tester, {
  List<Category>? items,
  Set<String> permissions = _all,
  ApiException? listError,
}) async {
  final repo = FakeCatalogRepository<Category>(_cat, items)
    ..listError = listError;
  await tester.pumpWidget(
    _wrap(const CategoriesPage(), [
      categoryRepositoryProvider.overrideWithValue(repo),
    ], permissions),
  );
  await tester.pumpAndSettle();
  return repo;
}

void main() {
  test('Paginated parses the API list shape', () {
    final p = Paginated.fromJson({
      'items': [
        {'id': 1, 'name': 'Drinks', 'is_active': true, 'sort_order': 0},
      ],
      'meta': {'current_page': 1, 'per_page': 20, 'total': 21, 'last_page': 2},
    }, Category.fromJson);

    expect(p.items.single.name, 'Drinks');
    expect(p.hasMore, isTrue);
  });

  test('Brand.fromJson parses the API resource', () {
    final b = Brand.fromJson({
      'id': 3,
      'name': 'Vinamilk',
      'description': null,
      'is_active': false,
    });
    expect(b.name, 'Vinamilk');
    expect(b.isActive, isFalse);
  });

  test('CatalogInput trims and sends null for blank description', () {
    expect(const CatalogInput(name: ' Tea ', description: '  ').toJson(), {
      'name': 'Tea',
      'description': null,
    });
  });

  group('CategoriesPage', () {
    testWidgets('shows categories', (tester) async {
      await _pumpCategories(
        tester,
        items: [_cat(1, 'Drinks'), _cat(2, 'Snacks')],
      );
      expect(find.text('Drinks'), findsOneWidget);
      expect(find.text('Snacks'), findsOneWidget);
    });

    testWidgets('shows empty state', (tester) async {
      await _pumpCategories(tester);
      expect(find.text('No categories yet'), findsOneWidget);
    });

    testWidgets('shows error state and retries', (tester) async {
      final repo = await _pumpCategories(
        tester,
        listError: const ApiException(
          message: 'Server error.',
          statusCode: 500,
        ),
      );
      expect(find.text('Server error.'), findsOneWidget);

      repo.listError = null;
      repo.items = [_cat(1, 'Drinks')];
      await tester.tap(find.text('Retry'));
      await tester.pumpAndSettle();
      expect(find.text('Drinks'), findsOneWidget);
    });

    testWidgets('search passes the query to the repository', (tester) async {
      final repo = await _pumpCategories(
        tester,
        items: [_cat(1, 'Drinks'), _cat(2, 'Snacks')],
      );
      await tester.enterText(find.byKey(const Key('catalog-search')), 'sna');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();

      expect(repo.lastQuery, 'sna');
      expect(find.text('Drinks'), findsNothing);
      expect(find.text('Snacks'), findsOneWidget);
    });

    testWidgets('view-only user sees no create/delete actions', (tester) async {
      await _pumpCategories(
        tester,
        items: [_cat(1, 'Drinks')],
        permissions: {'products.view'},
      );
      expect(find.byTooltip('New category'), findsNothing);
      expect(find.byTooltip('Delete'), findsNothing);
    });

    testWidgets('create shows API validation error then succeeds', (
      tester,
    ) async {
      await _pumpCategories(tester, items: [_cat(1, 'Drinks')]);

      await tester.tap(find.byTooltip('New category'));
      await tester.pumpAndSettle();
      await tester.enterText(find.byKey(const Key('catalog-name')), 'Drinks');
      await tester.tap(find.text('Save'));
      await tester.pumpAndSettle();
      expect(find.text('The name has already been taken.'), findsOneWidget);

      await tester.enterText(find.byKey(const Key('catalog-name')), 'Bakery');
      await tester.tap(find.text('Save'));
      await tester.pumpAndSettle();
      expect(find.byType(AlertDialog), findsNothing);
      expect(find.text('Bakery'), findsOneWidget);
    });

    testWidgets('delete after confirmation', (tester) async {
      final repo = await _pumpCategories(tester, items: [_cat(1, 'Drinks')]);
      await tester.tap(find.byTooltip('Delete'));
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(FilledButton, 'Delete'));
      await tester.pumpAndSettle();

      expect(repo.items, isEmpty);
      expect(find.text('No categories yet'), findsOneWidget);
    });
  });

  group('BrandsPage', () {
    Future<FakeCatalogRepository<Brand>> pumpBrands(
      WidgetTester tester, [
      List<Brand>? items,
    ]) async {
      final repo = FakeCatalogRepository<Brand>(_brand, items);
      await tester.pumpWidget(
        _wrap(const BrandsPage(), [
          brandRepositoryProvider.overrideWithValue(repo),
        ], _all),
      );
      await tester.pumpAndSettle();
      return repo;
    }

    testWidgets('lists brands and shows its own empty state', (tester) async {
      await pumpBrands(tester);
      expect(find.text('Brands'), findsOneWidget);
      expect(find.text('No brands yet'), findsOneWidget);
    });

    testWidgets('edit toggles active flag', (tester) async {
      final repo = await pumpBrands(tester, [_brand(1, 'Vinamilk')]);

      await tester.tap(find.text('Vinamilk'));
      await tester.pumpAndSettle();
      expect(find.text('Edit brand'), findsOneWidget);
      await tester.tap(find.byType(Switch));
      await tester.tap(find.text('Save'));
      await tester.pumpAndSettle();

      expect(repo.items.single.isActive, isFalse);
    });
  });
}
