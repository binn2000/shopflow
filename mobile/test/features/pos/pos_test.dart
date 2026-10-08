import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/customers/domain/customer.dart';
import 'package:mobile/features/customers/domain/customer_repository.dart';
import 'package:mobile/features/customers/presentation/customers_controller.dart';
import 'package:mobile/features/pos/data/pos_repository.dart';
import 'package:mobile/features/pos/domain/cart.dart';
import 'package:mobile/features/pos/domain/pricing.dart';
import 'package:mobile/features/pos/presentation/cart_controller.dart';
import 'package:mobile/features/pos/presentation/pos_page.dart';
import 'package:mobile/features/products/domain/product_repository.dart';
import 'package:mobile/features/products/domain/product_variant.dart';
import 'package:mobile/features/products/presentation/products_controller.dart';

import '../auth/fakes.dart';

const _coke = VariantLookup(
  variant: ProductVariant(
    id: 1,
    name: 'Can 330ml',
    sku: 'COKE-330',
    price: 12000,
  ),
  productId: 1,
  productName: 'Coca-Cola',
);
const _rice = VariantLookup(
  variant: ProductVariant(id: 2, name: 'Default', sku: 'RICE', price: 20000),
  productId: 2,
  productName: 'Rice 1kg',
  vatRate: 5,
);

class _Products implements ProductRepository {
  @override
  Future<VariantLookup> lookupByCode(String code) async => switch (code) {
    '8930000000019' || 'COKE-330' => _coke,
    'RICE' => _rice,
    _ => throw const ApiException(
      message: 'Resource not found.',
      statusCode: 404,
    ),
  };

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

class _Pos implements PosRepository {
  _Pos({this.canOverride = false});
  final bool canOverride;
  int approvals = 0;

  @override
  Future<PosConfig> config() async => PosConfig(
    cashierMaxDiscountPercent: 10,
    canOverrideDiscount: canOverride,
  );

  @override
  Future<DiscountApprovalGrant> approveDiscount(
    String email,
    String password,
  ) async {
    if (password != 'secret') {
      throw const ApiException(
        message: 'The given data was invalid.',
        statusCode: 422,
        errors: {
          'email': ['These credentials cannot approve discounts.'],
        },
      );
    }
    approvals++;
    return DiscountApprovalGrant(
      token: 'signed',
      approverName: 'Demo Manager',
      expiresAt: DateTime.now().add(const Duration(minutes: 30)),
    );
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

class _Customers implements CustomerRepository {
  final List<Customer> items = [
    const Customer(id: 7, name: 'Nguyễn Văn An', phone: '0912345678'),
  ];

  @override
  Future<Paginated<Customer>> list({String? query, int page = 1}) async =>
      Paginated(
        items: items,
        currentPage: 1,
        perPage: 50,
        total: items.length,
        lastPage: 1,
      );

  @override
  Future<Customer> create(CustomerInput input) async {
    final c = Customer(id: 8, name: input.name, phone: input.phone);
    items.add(c);
    return c;
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

ProviderContainer _container({bool canOverride = false}) => ProviderContainer(
  overrides: [
    posRepositoryProvider.overrideWithValue(_Pos(canOverride: canOverride)),
    authRepositoryProvider.overrideWithValue(
      FakeAuthRepository(
        restored: const User(
          id: 1,
          name: 'C',
          email: 'c@x',
          stores: [UserStore(id: 1, name: 'Main', code: 'MAIN')],
        ),
      ),
    ),
  ],
);

Future<_Pos> _pump(
  WidgetTester tester, {
  bool canOverride = false,
  Size size = const Size(800, 1000),
  List<UserStore> stores = const [UserStore(id: 1, name: 'Main', code: 'MAIN')],
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final pos = _Pos(canOverride: canOverride);
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        posRepositoryProvider.overrideWithValue(pos),
        productRepositoryProvider.overrideWithValue(_Products()),
        customerRepositoryProvider.overrideWithValue(_Customers()),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: User(
              id: 1,
              name: 'C',
              email: 'c@x',
              permissions: const {
                'orders.create',
                'customers.view',
                'customers.create',
              },
              stores: stores,
            ),
          ),
        ),
      ],
      child: const MaterialApp(home: PosPage()),
    ),
  );
  await tester.pumpAndSettle();
  return pos;
}

Future<void> _scan(WidgetTester tester, String code) async {
  await tester.enterText(find.byKey(const Key('pos-code')), code);
  await tester.testTextInput.receiveAction(TextInputAction.done);
  await tester.pumpAndSettle();
}

String? _total(WidgetTester tester) =>
    tester.widget<Text>(find.byKey(const Key('pos-total'))).data;

void main() {
  group('CartController', () {
    test('adds, merges scans, changes quantity and removes at 0', () async {
      final c = _container();
      addTearDown(c.dispose);
      await c.read(authControllerProvider.future);
      final cart = c.read(cartControllerProvider.notifier);

      cart.add(_coke);
      cart.add(_coke);
      cart.add(_rice);
      expect(c.read(cartControllerProvider).lines.first.quantity, 2);
      expect(c.read(cartControllerProvider).itemCount, 3);

      cart.setQuantity(1, 0);
      expect(c.read(cartControllerProvider).lines.single.sku, 'RICE');
    });

    test('switching store empties the cart', () async {
      final c = _container();
      addTearDown(c.dispose);
      await c.read(authControllerProvider.future);
      final cart = c.read(cartControllerProvider.notifier)..add(_coke);
      cart.setStore(2);
      expect(c.read(cartControllerProvider).isEmpty, isTrue);
      expect(c.read(cartControllerProvider).storeId, 2);
    });

    test(
      'approval needed only above the limit and only for cashiers',
      () async {
        final c = _container();
        addTearDown(c.dispose);
        await c.read(authControllerProvider.future);
        await c.read(posConfigProvider.future);
        final cart = c.read(cartControllerProvider.notifier)
          ..add(_coke); // 12.000

        cart.setLineDiscount(1, const Discount.amount(1200)); // exactly 10%
        expect(c.read(cartNeedsApprovalProvider), isFalse);
        cart.setLineDiscount(1, const Discount.amount(1201)); // > 10% as amount
        expect(c.read(cartNeedsApprovalProvider), isTrue);
        cart.setLineDiscount(1, null);
        cart.setOrderDiscount(const Discount.percent(11));
        expect(c.read(cartNeedsApprovalProvider), isTrue);

        cart.attachApproval(
          DiscountApprovalGrant(
            token: 't',
            approverName: 'M',
            expiresAt: DateTime.now().add(const Duration(minutes: 5)),
          ),
        );
        expect(c.read(cartNeedsApprovalProvider), isFalse);

        final m = _container(canOverride: true);
        addTearDown(m.dispose);
        await m.read(authControllerProvider.future);
        await m.read(posConfigProvider.future);
        m.read(cartControllerProvider.notifier)
          ..add(_coke)
          ..setOrderDiscount(const Discount.percent(50));
        expect(m.read(cartNeedsApprovalProvider), isFalse);
      },
    );

    test('quantity change can push a fixed discount over the limit', () async {
      final c = _container();
      addTearDown(c.dispose);
      await c.read(authControllerProvider.future);
      await c.read(posConfigProvider.future);
      final cart = c.read(cartControllerProvider.notifier)
        ..add(_coke, quantity: 2) // 24.000
        ..setLineDiscount(1, const Discount.amount(2400)); // 10%
      expect(c.read(cartNeedsApprovalProvider), isFalse);
      cart.setQuantity(1, 1); // base 12.000 → 20%
      expect(c.read(cartNeedsApprovalProvider), isTrue);
    });
  });

  testWidgets(
    'scan adds lines, repeated scan increments, unknown code errors',
    (tester) async {
      await _pump(tester);
      expect(find.text('Scan a product to start a sale'), findsOneWidget);

      await _scan(tester, '8930000000019');
      await _scan(tester, 'COKE-330');
      expect(find.text('Coca-Cola · Can 330ml'), findsOneWidget);
      expect(find.byKey(const Key('qty-1')), findsOneWidget);
      expect(find.text('12.000 ₫ × 2'), findsOneWidget);
      expect(_total(tester), '24.000 ₫');
      expect(find.text('incl. VAT 10%: 2.182 ₫'), findsOneWidget);

      await _scan(tester, 'NOPE');
      expect(find.text('No sellable product for "NOPE"'), findsOneWidget);
    },
  );

  testWidgets('line and order discounts with VAT split (shared vector case)', (
    tester,
  ) async {
    await _pump(tester);
    await _scan(tester, 'COKE-330');
    for (var i = 0; i < 2; i++) {
      await tester.tap(find.byTooltip('More'));
      await tester.pumpAndSettle();
    }
    expect(find.text('12.000 ₫ × 3'), findsOneWidget);
    await _scan(tester, 'RICE'); // 20.000, VAT 5%

    // 5% line discount on coke: 36.000 → 1.800
    await tester.tap(find.text('Coca-Cola · Can 330ml'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('discount-value')), '5');
    await tester.pump(); // enables Apply
    await tester.tap(find.text('Apply'));
    await tester.pumpAndSettle();
    expect(find.text('12.000 ₫ × 3  − 1.800 ₫'), findsOneWidget);

    // 7% order discount on 54.200 → 3.794
    await tester.tap(find.byKey(const Key('pos-order-discount')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('discount-value')), '7');
    await tester.pump();
    await tester.tap(find.text('Apply'));
    await tester.pumpAndSettle();

    expect(_total(tester), '50.406 ₫');
    expect(find.byKey(const Key('pos-needs-approval')), findsNothing); // ≤ 10%
  });

  testWidgets('cashier over the limit needs manager approval', (tester) async {
    final pos = await _pump(tester);
    await _scan(tester, 'COKE-330');

    await tester.tap(find.byKey(const Key('pos-order-discount')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('VND'));
    await tester.enterText(
      find.byKey(const Key('discount-value')),
      '2000',
    ); // 16.7%
    await tester.pump();
    expect(find.byKey(const Key('discount-over-limit')), findsOneWidget);
    await tester.tap(find.text('Apply'));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('pos-needs-approval')), findsOneWidget);

    await tester.tap(find.text('Approve'));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const Key('approval-email')),
      'manager@shopflow.test',
    );
    await tester.enterText(find.byKey(const Key('approval-password')), 'wrong');
    await tester.tap(find.widgetWithText(FilledButton, 'Approve'));
    await tester.pumpAndSettle();
    expect(
      find.text('These credentials cannot approve discounts.'),
      findsOneWidget,
    );

    await tester.enterText(
      find.byKey(const Key('approval-password')),
      'secret',
    );
    await tester.tap(find.widgetWithText(FilledButton, 'Approve'));
    await tester.pumpAndSettle();
    expect(pos.approvals, 1);
    expect(find.byKey(const Key('pos-needs-approval')), findsNothing);
    expect(find.text('Discount approved by Demo Manager'), findsOneWidget);
    expect(_total(tester), '10.000 ₫');
  });

  testWidgets('managers never see the approval banner', (tester) async {
    await _pump(tester, canOverride: true);
    await _scan(tester, 'COKE-330');
    await tester.tap(find.byKey(const Key('pos-order-discount')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('discount-value')), '50');
    await tester.pump();
    expect(find.byKey(const Key('discount-over-limit')), findsNothing);
    await tester.tap(find.text('Apply'));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('pos-needs-approval')), findsNothing);
    expect(_total(tester), '6.000 ₫');
  });

  testWidgets('pick an existing customer or create one at the till', (
    tester,
  ) async {
    await _pump(tester);
    expect(find.text('Walk-in customer'), findsOneWidget);

    await tester.tap(find.byKey(const Key('pos-customer')));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const Key('customer-picker-search')),
      'An',
    );
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Nguyễn Văn An'));
    await tester.pumpAndSettle();
    expect(find.text('Nguyễn Văn An'), findsOneWidget);

    await tester.tap(find.byKey(const Key('pos-customer')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('New customer'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('customer-name')), 'Khách mới');
    await tester.tap(find.text('Save'));
    await tester.pumpAndSettle();
    expect(find.text('Khách mới'), findsOneWidget);
  });

  testWidgets('quantity buttons and clear', (tester) async {
    await _pump(tester);
    await _scan(tester, 'COKE-330');
    await tester.tap(find.byTooltip('Less'));
    await tester.pumpAndSettle();
    expect(find.text('Scan a product to start a sale'), findsOneWidget);

    await _scan(tester, 'RICE');
    await tester.tap(find.text('Clear'));
    await tester.pumpAndSettle();
    expect(find.text('Scan a product to start a sale'), findsOneWidget);
  });

  testWidgets('wide screens show cart and summary side by side', (
    tester,
  ) async {
    await _pump(tester, size: const Size(1280, 800));
    expect(find.byType(VerticalDivider), findsOneWidget);
  });

  testWidgets('charge stays disabled until checkout exists', (tester) async {
    await _pump(tester);
    await _scan(tester, 'COKE-330');
    final button = tester.widget<FilledButton>(
      find.byKey(const Key('pos-charge')),
    );
    expect(button.onPressed, isNull);
    expect(find.text('Charge 12.000 ₫'), findsOneWidget);
  });

  testWidgets('user without stores', (tester) async {
    await _pump(tester, stores: const []);
    expect(find.text('You are not assigned to any store'), findsOneWidget);
  });
}
