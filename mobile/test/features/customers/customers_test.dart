import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/customers/domain/customer.dart';
import 'package:mobile/features/customers/domain/customer_history.dart';
import 'package:mobile/features/customers/presentation/customer_history_page.dart';
import 'package:mobile/features/orders/domain/order.dart';
import 'package:mobile/features/customers/domain/customer_repository.dart';
import 'package:mobile/features/customers/presentation/customers_controller.dart';
import 'package:mobile/features/customers/presentation/customers_page.dart';

import '../auth/fakes.dart';
import 'package:mobile/l10n/app_localizations.dart';

class FakeCustomerRepository implements CustomerRepository {
  FakeCustomerRepository(this.items);
  List<Customer> items;
  String? lastQuery;
  CustomerInput? lastInput;

  /// Mirrors App\Support\Phone::normalizeForSearch on the server.
  static String? _norm(String? p) {
    if (p == null) return null;
    if (p.trimLeft().startsWith('+84')) {
      return '0${p.trimLeft().substring(3).replaceAll(RegExp(r'\D'), '')}';
    }
    var d = p.replaceAll(RegExp(r'\D'), '');
    if (d.startsWith('84') && d.length >= 11) d = '0${d.substring(2)}';
    return d.isEmpty ? null : d;
  }

  @override
  Future<Paginated<Customer>> list({String? query, int page = 1}) async {
    lastQuery = query;
    final q = query?.toLowerCase() ?? '';
    final r = items
        .where(
          (c) =>
              c.name.toLowerCase().contains(q) ||
              (c.phone ?? '').contains(_norm(q) ?? '\u0000'),
        )
        .toList();
    return Paginated(
      items: r,
      currentPage: 1,
      perPage: 50,
      total: r.length,
      lastPage: 1,
    );
  }

  @override
  Future<Customer> create(CustomerInput input) async {
    lastInput = input;
    final phone = _norm(input.toJson()['phone'] as String?);
    if (phone != null && items.any((c) => c.phone == phone)) {
      throw const ApiException(
        message: 'The given data was invalid.',
        statusCode: 422,
        errors: {
          'phone': ['A customer with this phone number already exists.'],
        },
      );
    }
    final c = Customer(
      id: 100 + items.length,
      code: 'CUS-0001${items.length}',
      name: input.name,
      phone: phone,
    );
    items = [...items, c];
    return c;
  }

  @override
  Future<Customer> update(int id, CustomerInput input) async {
    lastInput = input;
    final c = Customer(id: id, name: input.name, phone: _norm(input.phone));
    items = [for (final x in items) x.id == id ? c : x];
    return c;
  }

  final List<int> historyPages = [];

  @override
  Future<Paginated<Order>> orders(int customerId, {int page = 1}) async {
    historyPages.add(page);
    return Paginated(
      items: [
        Order(
          id: 9,
          code: 'ORD-000009',
          status: OrderStatus.completed,
          storeId: 2,
          storeName: 'Branch',
          total: 50000,
          returnedTotal: 12000,
          createdAt: DateTime(2026, 10, 8, 9, 30),
          itemsCount: 2,
        ),
      ],
      currentPage: 1,
      perPage: 20,
      total: 1,
      lastPage: 1,
    );
  }

  @override
  Future<CustomerSummary> summary(int customerId) async => CustomerSummary(
    ordersCount: 3,
    cancelledCount: 1,
    totalSpent: 188000,
    returnedTotal: 12000,
    averageOrderValue: 66667,
    lastOrderAt: DateTime(2026, 10, 8, 9, 30),
  );

  @override
  Future<void> delete(int id) async =>
      items = items.where((c) => c.id != id).toList();
}

const _an = Customer(
  id: 1,
  code: 'CUS-000001',
  name: 'Nguyễn Văn An',
  phone: '0912345678',
);
const _binh = Customer(id: 2, name: 'Trần Thị Bình', phone: '0987654321');

Future<FakeCustomerRepository> _pump(
  WidgetTester tester,
  Set<String> permissions, {
  Locale? locale,
}) async {
  final repo = FakeCustomerRepository([_an, _binh]);
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        customerRepositoryProvider.overrideWithValue(repo),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: User(
              id: 1,
              name: 'U',
              email: 'u@x',
              permissions: permissions,
            ),
          ),
        ),
      ],
      child: MaterialApp(
        locale: locale,
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        home: CustomersPage(),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return repo;
}

const _cashier = {'customers.view', 'customers.create', 'orders.view'};
const _manager = {
  'customers.view',
  'customers.create',
  'customers.update',
  'customers.delete',
};

void main() {
  test('CustomerInput sends blanks as null', () {
    expect(const CustomerInput(name: ' An ', phone: ' ', email: '').toJson(), {
      'name': 'An',
      'phone': null,
      'email': null,
      'address': null,
      'note': null,
      'is_active': true,
    });
  });

  testWidgets('customers speak Vietnamese', (tester) async {
    await _pump(tester, {
      'customers.view',
      'customers.create',
    }, locale: const Locale('vi'));
    expect(find.text('Khách hàng'), findsOneWidget);
    await tester.tap(find.byTooltip('Khách hàng mới'));
    await tester.pumpAndSettle();
    expect(find.text('Điện thoại'), findsOneWidget);
    expect(find.text('Lưu'), findsOneWidget);
  });

  testWidgets('lists customers with phone and code', (tester) async {
    await _pump(tester, _cashier);
    expect(find.text('Nguyễn Văn An'), findsOneWidget);
    expect(find.text('0912345678 · CUS-000001'), findsOneWidget);
  });

  testWidgets('search by phone in any format', (tester) async {
    final repo = await _pump(tester, _cashier);
    await tester.enterText(
      find.byKey(const Key('customer-search')),
      '+84 987 654',
    );
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();
    expect(repo.lastQuery, '+84 987 654');
    expect(find.text('Trần Thị Bình'), findsOneWidget);
    expect(find.text('Nguyễn Văn An'), findsNothing);
  });

  testWidgets('cashier creates a customer; duplicate phone shows error', (
    tester,
  ) async {
    await _pump(tester, _cashier);
    expect(find.byTooltip('Delete'), findsNothing);

    await tester.tap(find.byTooltip('New customer'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('customer-name')), 'Lê Cường');
    await tester.enterText(
      find.byKey(const Key('customer-phone')),
      '0912 345 678',
    );
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(
      find.text('A customer with this phone number already exists.'),
      findsOneWidget,
    );

    await tester.enterText(
      find.byKey(const Key('customer-phone')),
      '0909111222',
    );
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(find.byType(AlertDialog), findsNothing);
    expect(find.text('Lê Cường'), findsOneWidget);
  });

  testWidgets('cashier cannot open edit', (tester) async {
    await _pump(tester, _cashier);
    await tester.tap(find.text('Nguyễn Văn An'));
    await tester.pumpAndSettle();
    expect(find.text('Edit customer'), findsNothing);
  });

  testWidgets('manager edits and deletes', (tester) async {
    final repo = await _pump(tester, _manager);

    await tester.tap(find.text('Nguyễn Văn An'));
    await tester.pumpAndSettle();
    expect(find.text('Edit customer'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('customer-name')), 'An Nguyễn');
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(find.text('An Nguyễn'), findsOneWidget);

    await tester.tap(find.byTooltip('Delete').first);
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Delete'));
    await tester.pumpAndSettle();
    expect(repo.items.length, 1);
  });

  testWidgets('no create button without customers.create', (tester) async {
    await _pump(tester, {'customers.view'});
    expect(find.byTooltip('New customer'), findsNothing);
  });

  testWidgets('the history button opens the purchase history with totals', (
    tester,
  ) async {
    final repo = FakeCustomerRepository([_an]);
    final router = GoRouter(
      routes: [
        GoRoute(
          path: '/',
          builder: (_, _) => const CustomersPage(),
          routes: [
            GoRoute(
              path: 'customers/:id/history',
              builder: (_, s) => CustomerHistoryPage(
                customerId: int.parse(s.pathParameters['id']!),
                customerName: s.extra as String?,
              ),
            ),
          ],
        ),
      ],
    );
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          customerRepositoryProvider.overrideWithValue(repo),
          authRepositoryProvider.overrideWithValue(
            FakeAuthRepository(
              restored: const User(
                id: 1,
                name: 'U',
                email: 'u@x',
                permissions: {'customers.view', 'orders.view'},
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

    router.push('/customers/1/history', extra: 'Nguyễn Văn An');
    await tester.pumpAndSettle();

    expect(find.text('Nguyễn Văn An'), findsOneWidget);
    expect(find.byKey(const Key('hist-spent')), findsOneWidget);
    expect(
      tester.widget<Text>(find.byKey(const Key('hist-spent'))).data,
      '188.000 ₫',
    );
    expect(tester.widget<Text>(find.byKey(const Key('hist-orders'))).data, '3');
    expect(find.textContaining('Returned 12.000 ₫'), findsOneWidget);
    expect(find.text('ORD-000009'), findsOneWidget);
    expect(find.textContaining('Branch'), findsOneWidget);
    expect(find.textContaining('returned 12.000 ₫'), findsOneWidget);
  });

  testWidgets('users without orders.view get no history button', (
    tester,
  ) async {
    await _pump(tester, {'customers.view'});
    expect(find.byTooltip('Purchase history'), findsNothing);
  });

  testWidgets('users with orders.view see the history button', (tester) async {
    await _pump(tester, _cashier);
    expect(find.byTooltip('Purchase history'), findsWidgets);
  });
}
