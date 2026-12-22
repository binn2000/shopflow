import 'package:flutter/material.dart';
import '../../support/offline_support.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/cash/domain/cash_shift.dart';
import 'package:mobile/features/cash/presentation/cash_controller.dart';
import 'package:mobile/features/customers/domain/customer.dart';
import 'package:mobile/features/customers/domain/customer_repository.dart';
import 'package:mobile/features/customers/presentation/customers_controller.dart';
import 'package:mobile/features/orders/domain/order.dart';
import 'package:mobile/features/pos/data/pos_repository.dart';
import 'package:mobile/features/pos/domain/cart.dart';
import 'package:mobile/features/pos/domain/pricing.dart';
import 'package:mobile/features/pos/presentation/cart_controller.dart';
import 'package:mobile/features/pos/presentation/pos_page.dart';
import 'package:mobile/features/products/domain/product_repository.dart';
import 'package:mobile/features/products/domain/product_variant.dart';
import 'package:mobile/features/products/presentation/products_controller.dart';

import '../auth/fakes.dart';
import 'package:mobile/l10n/app_localizations.dart';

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
  int? cokePrice;

  @override
  Future<VariantLookup> lookupByCode(String code) async => switch (code) {
    '8930000000019' || 'COKE-330' when cokePrice != null => VariantLookup(
      variant: ProductVariant(
        id: 1,
        name: 'Can 330ml',
        sku: 'COKE-330',
        price: cokePrice!,
      ),
      productId: 1,
      productName: 'Coca-Cola',
    ),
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
  final products = _Products();

  _Pos({this.canOverride = false});
  final bool canOverride;
  int approvals = 0;
  final List<Cart> approvedCarts = [];

  /// Checkout calls (cart as sent, payments); [failNext] makes the next call
  /// throw instead (e.g. a network error) before succeeding on retry.
  final List<(Cart, List<PaymentInput>)> checkouts = [];
  ApiException? failNext;

  @override
  Future<PosConfig> config() async => PosConfig(
    cashierMaxDiscountPercent: 10,
    canOverrideDiscount: canOverride,
  );

  @override
  Future<DiscountApprovalGrant> approveDiscount(
    String email,
    String password,
    Cart cart,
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
    approvedCarts.add(cart);
    return DiscountApprovalGrant(
      token: 'signed',
      approverName: 'Demo Manager',
      expiresAt: DateTime.now().add(const Duration(minutes: 30)),
    );
  }

  @override
  Future<Order> checkout(Cart cart, List<PaymentInput> payments) async {
    checkouts.add((cart, payments));
    final fail = failNext;
    if (fail != null) {
      failNext = null;
      throw fail;
    }
    final total = cart.pricing.total;
    final nonCash = payments
        .where((p) => p.method != PaymentMethod.cash)
        .fold(0, (a, p) => a + p.amount);
    final change = payments.fold(0, (a, p) => a + p.amount) - total;
    return Order(
      id: 99,
      code: 'ORD-000099',
      status: OrderStatus.completed,
      storeId: cart.storeId!,
      total: total,
      changeDue: change,
      createdAt: DateTime(2026, 10, 8, 9, 30),
      payments: [
        for (final p in payments)
          OrderPayment(
            method: p.method,
            amount: p.method == PaymentMethod.cash ? total - nonCash : p.amount,
            tendered: p.amount,
            change: p.method == PaymentMethod.cash ? change : 0,
            refunded: false,
          ),
      ],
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
    memoryOfflineStore(),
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
  Set<String> extraPermissions = const {},
  CashRepository? cash,
  Locale? locale,
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final pos = _Pos(canOverride: canOverride);
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        memoryOfflineStore(),
        posRepositoryProvider.overrideWithValue(pos),
        productRepositoryProvider.overrideWithValue(pos.products),
        customerRepositoryProvider.overrideWithValue(_Customers()),
        if (cash != null) cashRepositoryProvider.overrideWithValue(cash),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: User(
              id: 1,
              name: 'C',
              email: 'c@x',
              permissions: {
                'orders.create',
                'customers.view',
                'customers.create',
                ...extraPermissions,
              },
              stores: stores,
            ),
          ),
        ),
      ],
      child: MaterialApp(
        locale: locale,
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        home: PosPage(),
      ),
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

    test('approval is dropped when the approved sale changes', () async {
      final c = _container();
      addTearDown(c.dispose);
      await c.read(authControllerProvider.future);
      await c.read(posConfigProvider.future);
      final cart = c.read(cartControllerProvider.notifier)
        ..add(_coke)
        ..setOrderDiscount(const Discount.percent(20));
      final grant = DiscountApprovalGrant(
        token: 't',
        approverName: 'M',
        expiresAt: DateTime.now().add(const Duration(minutes: 5)),
      );

      cart.attachApproval(grant);
      cart.setCustomer(const Customer(id: 7, name: 'An')); // not part of it
      expect(c.read(cartControllerProvider).approval, isNotNull);

      cart.setQuantity(1, 2);
      expect(c.read(cartControllerProvider).approval, isNull);
      expect(c.read(cartNeedsApprovalProvider), isTrue);

      cart.attachApproval(grant);
      cart.add(_rice);
      expect(c.read(cartControllerProvider).approval, isNull);
    });

    test('one sale key per sale; sent with lines and discounts', () async {
      final c = _container();
      addTearDown(c.dispose);
      await c.read(authControllerProvider.future);
      final cart = c.read(cartControllerProvider.notifier);
      final key = c.read(cartControllerProvider).saleKey;
      expect(
        key,
        matches(
          RegExp(
            r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
          ),
        ),
      );

      cart
        ..add(_coke)
        ..setLineDiscount(1, const Discount.amount(1000))
        ..setOrderDiscount(const Discount.percent(5));
      expect(c.read(cartControllerProvider).saleKey, key);
      expect(c.read(cartControllerProvider).toSaleJson(), {
        'lines': [
          {
            'product_variant_id': 1,
            'quantity': 1,
            'discount': {'type': 'amount', 'value': 1000},
          },
        ],
        'order_discount': {'type': 'percent', 'value': 5},
      });

      cart.clear();
      expect(c.read(cartControllerProvider).saleKey, isNot(key));
    });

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

  testWidgets('the till and the payment dialog speak Vietnamese', (
    tester,
  ) async {
    await _pump(tester, locale: const Locale('vi'));
    expect(find.text('Quét sản phẩm để bắt đầu bán'), findsOneWidget);

    await _scan(tester, 'COKE-330');
    await _scan(tester, 'NOPE');
    expect(find.text('Không có sản phẩm bán được cho "NOPE"'), findsOneWidget);
    expect(find.text('Khách lẻ'), findsOneWidget);
    expect(find.text('đã gồm VAT 10%: 1.091 ₫'), findsOneWidget);

    await tester.tap(find.byKey(const Key('pos-charge')));
    await tester.pumpAndSettle();
    expect(find.text('Xác nhận thanh toán'), findsOneWidget);
    expect(find.text('Tiền khách đưa'), findsOneWidget);
    expect(find.text('Tiền mặt'), findsOneWidget);
  });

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
    // The approval request describes this exact sale (ADR-020).
    expect(pos.approvedCarts.single.storeId, 1);
    expect(pos.approvedCarts.single.toSaleJson()['order_discount'], {
      'type': 'amount',
      'value': 2000,
    });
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

  testWidgets('cash checkout shows change and starts a new sale', (
    tester,
  ) async {
    final pos = await _pump(tester);
    expect(
      tester
          .widget<FilledButton>(find.byKey(const Key('pos-charge')))
          .onPressed,
      isNull,
    ); // empty cart
    await _scan(tester, 'COKE-330');
    await _scan(tester, 'RICE'); // 32.000

    await tester.tap(find.byKey(const Key('pos-charge')));
    await tester.pumpAndSettle();
    expect(find.text('Charge 32.000 ₫'), findsWidgets);
    await tester.tap(find.byKey(const Key('cash-50000')));
    await tester.pumpAndSettle();
    expect(
      tester.widget<Text>(find.byKey(const Key('payment-change'))).data,
      '18.000 ₫',
    );
    await tester.tap(find.byKey(const Key('payment-confirm')));
    await tester.pumpAndSettle();

    expect(pos.checkouts, hasLength(1));
    final (sent, payments) = pos.checkouts.single;
    expect(sent.lines, hasLength(2));
    expect(payments.single.method, PaymentMethod.cash);
    expect(payments.single.amount, 50000);
    expect(find.text('Paid · ORD-000099'), findsOneWidget);
    expect(
      tester.widget<Text>(find.byKey(const Key('receipt-change'))).data,
      'Change: 18.000 ₫',
    );

    await tester.tap(find.byKey(const Key('receipt-new-sale')));
    await tester.pumpAndSettle();
    expect(find.text('Scan a product to start a sale'), findsOneWidget);

    // The next sale has a new idempotency key.
    await _scan(tester, 'RICE');
    await tester.tap(find.byKey(const Key('pos-charge')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('payment-confirm')));
    await tester.pumpAndSettle();
    expect(pos.checkouts, hasLength(2));
    expect(pos.checkouts[1].$1.saleKey, isNot(sent.saleKey));
  });

  testWidgets(
    'a checkout that cannot reach the server is saved on the device and shown as offline',
    (tester) async {
      final pos = await _pump(tester);
      await _scan(tester, 'COKE-330');
      pos.failNext = const ApiException(
        message: 'Cannot reach the server. Check your connection.',
      );

      await tester.tap(find.byKey(const Key('pos-charge')));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('payment-confirm')));
      await tester.pumpAndSettle();

      expect(pos.checkouts, hasLength(1));
      expect(find.byKey(const Key('receipt-offline-note')), findsOneWidget);
      expect(find.textContaining('Paid · OFF-'), findsOneWidget);

      await tester.tap(find.byKey(const Key('receipt-new-sale')));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('offline-banner')), findsOneWidget);
      expect(
        find.textContaining('1 sale(s) saved on this device'),
        findsOneWidget,
      );
    },
  );

  testWidgets('checkout errors from the server are explained', (tester) async {
    final pos = await _pump(tester);
    await _scan(tester, 'COKE-330');
    await tester.tap(find.byKey(const Key('pos-charge')));
    await tester.pumpAndSettle();

    pos.failNext = const ApiException(
      message: 'Insufficient stock.',
      statusCode: 409,
      errors: {
        'stock': [
          {
            'product_variant_id': 1,
            'sku': 'COKE-330',
            'available': 0,
            'requested': 1,
          },
        ],
      },
    );
    await tester.tap(find.byKey(const Key('payment-confirm')));
    await tester.pumpAndSettle();
    expect(
      find.text('Not enough stock. COKE-330: only 0 left.'),
      findsOneWidget,
    );

    pos.failNext = const ApiException(
      message: 'Prices changed.',
      statusCode: 409,
      errors: {
        'pricing': {'expected_total': 12000, 'total': 13000},
      },
    );
    await tester.tap(find.byKey(const Key('payment-confirm')));
    await tester.pumpAndSettle();
    expect(find.textContaining('the total is now 13.000 ₫'), findsOneWidget);
    expect(find.text('Coca-Cola · Can 330ml'), findsOneWidget); // cart kept

    // The shelf price went up: refresh instead of rescanning.
    pos.products.cokePrice = 13000;
    await tester.tap(find.byKey(const Key('payment-refresh-prices')));
    await tester.pumpAndSettle();
    expect(find.textContaining('Prices updated'), findsOneWidget);
    expect(find.byKey(const Key('payment-refresh-prices')), findsNothing);
    final container = ProviderScope.containerOf(
      tester.element(find.byKey(const Key('payment-confirm'))),
    );
    expect(
      container.read(cartControllerProvider).lines.single.unitPrice,
      13000,
    );
  });

  testWidgets('split payment: card then cash with change', (tester) async {
    final pos = await _pump(tester);
    await _scan(tester, 'RICE');
    await _scan(tester, 'RICE'); // 40.000

    await tester.tap(find.byKey(const Key('pos-charge')));
    await tester.pumpAndSettle();
    // First row: switch cash → card for 30.000.
    await tester.tap(find.byKey(const Key('payment-method-0')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Card').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('payment-amount-0')), '30000');
    await tester.pumpAndSettle();
    expect(
      tester.widget<Text>(find.byKey(const Key('payment-remaining'))).data,
      '10.000 ₫',
    );
    await tester.tap(find.byKey(const Key('payment-add'))); // cash, prefilled
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('payment-amount-1')), '20000');
    await tester.pumpAndSettle();
    expect(
      tester.widget<Text>(find.byKey(const Key('payment-change'))).data,
      '10.000 ₫',
    );

    await tester.tap(find.byKey(const Key('payment-confirm')));
    await tester.pumpAndSettle();
    final payments = pos.checkouts.single.$2;
    expect(payments.map((p) => p.method), [
      PaymentMethod.card,
      PaymentMethod.cash,
    ]);
    expect(payments.map((p) => p.amount), [30000, 20000]);
  });

  testWidgets('charge is blocked while a discount waits for approval', (
    tester,
  ) async {
    await _pump(tester);
    await _scan(tester, 'COKE-330');
    await tester.tap(find.byKey(const Key('pos-order-discount')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('discount-value')), '50');
    await tester.pump();
    await tester.tap(find.text('Apply'));
    await tester.pumpAndSettle();
    expect(
      tester
          .widget<FilledButton>(find.byKey(const Key('pos-charge')))
          .onPressed,
      isNull,
    );
  });

  testWidgets('user without stores', (tester) async {
    await _pump(tester, stores: const []);
    expect(find.text('You are not assigned to any store'), findsOneWidget);
  });

  testWidgets(
    'a closed cash drawer is flagged at the till for those who can open it',
    (tester) async {
      await _pump(
        tester,
        extraPermissions: const {'cash.manage'},
        cash: _ClosedDrawer(),
      );
      expect(find.byKey(const Key('pos-drawer-banner')), findsOneWidget);
      expect(find.text('The cash drawer is closed'), findsOneWidget);
    },
  );

  testWidgets('no banner when the drawer is open or the user cannot open it', (
    tester,
  ) async {
    await _pump(
      tester,
      extraPermissions: const {'cash.manage'},
      cash: _OpenDrawer(),
    );
    expect(find.byKey(const Key('pos-drawer-banner')), findsNothing);
  });

  testWidgets('a cashier without cash.manage never sees the banner', (
    tester,
  ) async {
    await _pump(tester, cash: _ClosedDrawer());
    expect(find.byKey(const Key('pos-drawer-banner')), findsNothing);
  });
}

class _ClosedDrawer implements CashRepository {
  @override
  Future<CashShift?> current(int storeId) async => null;

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

class _OpenDrawer implements CashRepository {
  @override
  Future<CashShift?> current(int storeId) async => CashShift(
    id: 1,
    code: 'SHF-000001',
    storeId: storeId,
    isOpen: true,
    openedAt: DateTime(2026, 10, 14, 8),
    openingFloat: 0,
  );

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}
