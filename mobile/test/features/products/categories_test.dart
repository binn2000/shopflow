import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/products/domain/category.dart';
import 'package:mobile/features/products/domain/category_repository.dart';
import 'package:mobile/features/products/presentation/categories_controller.dart';
import 'package:mobile/features/products/presentation/categories_page.dart';

import '../auth/fakes.dart';

class FakeCategoryRepository implements CategoryRepository {
  FakeCategoryRepository([List<Category>? items]) : items = items ?? [];
  List<Category> items;
  ApiException? listError;
  String? lastQuery;
  int _nextId = 100;

  @override
  Future<Paginated<Category>> list({String? query, int page = 1}) async {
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
  Future<Category> create(CategoryInput input) async {
    if (items.any((c) => c.name == input.name)) {
      throw const ApiException(
        message: 'The given data was invalid.',
        statusCode: 422,
        errors: {
          'name': ['The name has already been taken.'],
        },
      );
    }
    final c = Category(id: _nextId++, name: input.name!);
    items = [...items, c];
    return c;
  }

  @override
  Future<Category> update(int id, CategoryInput input) async {
    final c = Category(id: id, name: input.name!, isActive: input.isActive!);
    items = [for (final x in items) x.id == id ? c : x];
    return c;
  }

  @override
  Future<void> delete(int id) async =>
      items = items.where((c) => c.id != id).toList();
}

class _FakeAuthWithUser extends FakeAuthRepository {
  _FakeAuthWithUser(User user) : super(restored: user);
}

User _userWith(Set<String> permissions) =>
    User(id: 1, name: 'U', email: 'u@shopflow.test', permissions: permissions);

const _all = {
  'products.view',
  'products.create',
  'products.update',
  'products.delete',
};

Future<FakeCategoryRepository> _pump(
  WidgetTester tester, {
  List<Category>? items,
  Set<String> permissions = _all,
  ApiException? listError,
}) async {
  final repo = FakeCategoryRepository(items)..listError = listError;
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        categoryRepositoryProvider.overrideWithValue(repo),
        authRepositoryProvider.overrideWithValue(
          _FakeAuthWithUser(_userWith(permissions)),
        ),
      ],
      child: const MaterialApp(home: CategoriesPage()),
    ),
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

  test('CategoryInput trims and sends null for blank description', () {
    expect(const CategoryInput(name: ' Tea ', description: '  ').toJson(), {
      'name': 'Tea',
      'description': null,
    });
  });

  testWidgets('shows categories', (tester) async {
    await _pump(
      tester,
      items: const [
        Category(id: 1, name: 'Drinks'),
        Category(id: 2, name: 'Snacks'),
      ],
    );
    expect(find.text('Drinks'), findsOneWidget);
    expect(find.text('Snacks'), findsOneWidget);
  });

  testWidgets('shows empty state', (tester) async {
    await _pump(tester);
    expect(find.text('No categories yet'), findsOneWidget);
  });

  testWidgets('shows error state and retries', (tester) async {
    final repo = await _pump(
      tester,
      listError: const ApiException(message: 'Server error.', statusCode: 500),
    );
    expect(find.text('Server error.'), findsOneWidget);

    repo.listError = null;
    repo.items = const [Category(id: 1, name: 'Drinks')];
    await tester.tap(find.text('Retry'));
    await tester.pumpAndSettle();
    expect(find.text('Drinks'), findsOneWidget);
  });

  testWidgets('search passes the query to the repository', (tester) async {
    final repo = await _pump(
      tester,
      items: const [
        Category(id: 1, name: 'Drinks'),
        Category(id: 2, name: 'Snacks'),
      ],
    );
    await tester.enterText(find.byKey(const Key('category-search')), 'sna');
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();

    expect(repo.lastQuery, 'sna');
    expect(find.text('Drinks'), findsNothing);
    expect(find.text('Snacks'), findsOneWidget);
  });

  testWidgets('view-only user sees no create/delete actions', (tester) async {
    await _pump(
      tester,
      items: const [Category(id: 1, name: 'Drinks')],
      permissions: {'products.view'},
    );
    expect(find.byTooltip('New category'), findsNothing);
    expect(find.byTooltip('Delete'), findsNothing);
  });

  testWidgets('create shows API validation error then succeeds', (
    tester,
  ) async {
    await _pump(tester, items: const [Category(id: 1, name: 'Drinks')]);

    await tester.tap(find.byTooltip('New category'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('category-name')), 'Drinks');
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(find.text('The name has already been taken.'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('category-name')), 'Bakery');
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(find.byType(AlertDialog), findsNothing);
    expect(find.text('Bakery'), findsOneWidget);
  });

  testWidgets('delete after confirmation', (tester) async {
    final repo = await _pump(
      tester,
      items: const [Category(id: 1, name: 'Drinks')],
    );
    await tester.tap(find.byTooltip('Delete'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Delete'));
    await tester.pumpAndSettle();

    expect(repo.items, isEmpty);
    expect(find.text('No categories yet'), findsOneWidget);
  });
}
