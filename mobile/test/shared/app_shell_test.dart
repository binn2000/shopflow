import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/dashboard/presentation/home_page.dart';
import 'package:mobile/features/notifications/presentation/notifications_controller.dart';
import 'package:mobile/features/reports/presentation/reports_controller.dart';
import 'package:mobile/shared/layout/app_shell.dart';
import 'package:mobile/shared/layout/nav_destinations.dart';

import '../features/auth/fakes.dart';
import '../features/reports/report_fixtures.dart';
import '../support/fakes.dart';
import 'package:mobile/l10n/app_localizations.dart';
import 'package:mobile/l10n/app_localizations_en.dart';

const _store = UserStore(id: 1, name: 'Main', code: 'MAIN');

User _user(Set<String> permissions) => User(
  id: 1,
  name: 'Minh',
  email: 'm@x',
  permissions: permissions,
  stores: const [_store],
);

const _cashier = {
  'orders.create',
  'orders.view',
  'customers.view',
  'products.view',
  'inventory.view',
};
const _manager = {
  ..._cashier,
  'reports.view',
  'purchases.view',
  'suppliers.view',
};

Future<FakeAuthRepository> _pump(
  WidgetTester tester, {
  required User user,
  required Size size,
  String initial = '/',
  FakeReports? reports,
  FakeNotificationRepository? notifications,
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final auth = FakeAuthRepository(restored: user);
  Widget page(String name) => Scaffold(
    body: Center(child: Text('page $name', key: Key('page-$name'))),
  );
  final router = GoRouter(
    initialLocation: initial,
    routes: [
      ShellRoute(
        builder: (_, state, child) =>
            AppShell(location: state.uri.path, child: child),
        routes: [
          GoRoute(path: '/', builder: (_, _) => const HomePage()),
          GoRoute(path: '/pos', builder: (_, _) => page('pos')),
          GoRoute(
            path: '/orders',
            builder: (_, _) => page('orders'),
            routes: [
              GoRoute(
                path: ':store/:id',
                builder: (_, s) => page('order ${s.pathParameters['id']}'),
              ),
            ],
          ),
          GoRoute(path: '/customers', builder: (_, _) => page('customers')),
          GoRoute(path: '/products', builder: (_, _) => page('products')),
          GoRoute(path: '/inventory', builder: (_, _) => page('inventory')),
          GoRoute(path: '/reports', builder: (_, _) => page('reports')),
          GoRoute(
            path: '/notifications',
            builder: (_, _) => page('notifications'),
          ),
        ],
      ),
    ],
  );
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        authRepositoryProvider.overrideWithValue(auth),
        reportRepositoryProvider.overrideWithValue(reports ?? FakeReports()),
        notificationRepositoryProvider.overrideWithValue(
          notifications ?? FakeNotificationRepository(),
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
  return auth;
}

List<String> _railLabels(WidgetTester tester) => tester
    .widget<NavigationRail>(find.byKey(const Key('app-rail')))
    .destinations
    .map((d) => (d.label as Text).data!)
    .toList();

void main() {
  group('navigation destinations', () {
    test('each user sees only the sections their permissions open', () {
      List<String> labels(Set<String> p) => destinationsFor(
        _user(p),
      ).map((d) => d.label(AppLocalizationsEn())).toList();

      expect(labels(const {}), ['Home', 'Notifications', 'My account']);
      expect(labels(_cashier), [
        'Home',
        'Point of sale',
        'Orders',
        'Web orders',
        'Customers',
        'Products',
        'Stock',
        'Transfers',
        'Notifications',
        'My account',
      ]);
      expect(
        labels(_manager),
        containsAll(['Reports', 'Exports', 'Purchase orders', 'Suppliers']),
      );
      expect(labels(_manager), isNot(contains('Audit log')));
      expect(
        labels(_manager),
        isNot(contains('Staff')),
      ); // users.view is not in the test manager's set
      expect(labels({..._manager, 'users.view'}), contains('Staff'));
      expect(labels({..._manager, 'audit.view'}), contains('Audit log'));
    });

    test('a detail page belongs to its section; home only matches itself', () {
      final orders = staffDestinations.firstWhere((d) => d.path == '/orders');
      final home = staffDestinations.first;

      expect(orders.matches('/orders'), isTrue);
      expect(orders.matches('/orders/1/7'), isTrue);
      expect(orders.matches('/orders-archive'), isFalse);
      expect(home.matches('/'), isTrue);
      expect(home.matches('/orders'), isFalse);
    });
  });

  group('wide screens', () {
    const wide = Size(1400, 900);

    testWidgets(
      'show a rail with the permitted sections and highlight the current one',
      (tester) async {
        await _pump(
          tester,
          user: _user(_manager),
          size: wide,
          initial: '/orders',
        );

        expect(
          _railLabels(tester),
          containsAll(['Home', 'Point of sale', 'Orders', 'Reports']),
        );
        expect(_railLabels(tester), isNot(contains('Audit log')));
        final rail = tester.widget<NavigationRail>(
          find.byKey(const Key('app-rail')),
        );
        expect(
          rail.destinations[rail.selectedIndex!].label,
          isA<Text>().having((t) => t.data, 'label', 'Orders'),
        );
        expect(
          rail.extended,
          isTrue,
        ); // wide enough for labels beside the icons
      },
    );

    testWidgets('choosing a section opens it and keeps the rail', (
      tester,
    ) async {
      await _pump(tester, user: _user(_manager), size: wide);

      await tester.tap(find.text('Customers'));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('page-customers')), findsOneWidget);
      expect(find.byKey(const Key('app-rail')), findsOneWidget);

      await tester.tap(find.text('Reports'));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('page-reports')), findsOneWidget);
    });

    testWidgets('a detail page stays inside its section', (tester) async {
      await _pump(
        tester,
        user: _user(_manager),
        size: wide,
        initial: '/orders/1/7',
      );

      final rail = tester.widget<NavigationRail>(
        find.byKey(const Key('app-rail')),
      );
      expect(
        (rail.destinations[rail.selectedIndex!].label as Text).data,
        'Orders',
      );
      expect(find.byKey(const Key('page-order 7')), findsOneWidget);
    });

    testWidgets(
      'ordinary pages are a centred column, the POS uses the whole width',
      (tester) async {
        await _pump(
          tester,
          user: _user(_manager),
          size: const Size(1800, 900),
          initial: '/customers',
        );
        final railWidth = tester
            .getSize(find.byKey(const Key('app-rail')))
            .width;
        final column = tester
            .getSize(find.byKey(const Key('page-customers')).first)
            .width;
        expect(column, lessThan(1800 - railWidth));

        final scaffold = find
            .ancestor(
              of: find.byKey(const Key('page-customers')),
              matching: find.byType(Scaffold),
            )
            .first;
        expect(tester.getSize(scaffold).width, 1100);

        await tester.tap(find.text('Point of sale'));
        await tester.pumpAndSettle();
        final posScaffold = find
            .ancestor(
              of: find.byKey(const Key('page-pos')),
              matching: find.byType(Scaffold),
            )
            .first;
        expect(tester.getSize(posScaffold).width, greaterThan(1100));
      },
    );

    testWidgets('the rail shows unread notifications and can sign out', (
      tester,
    ) async {
      final auth = await _pump(
        tester,
        user: _user(_cashier),
        size: wide,
        notifications: FakeNotificationRepository([
          notification('1'),
          notification('2'),
        ]),
      );

      expect(
        find.descendant(
          of: find.byKey(const Key('app-rail')),
          matching: find.text('2'),
        ),
        findsOneWidget,
      );

      await tester.tap(find.byKey(const Key('rail-sign-out')));
      await tester.pumpAndSettle();
      expect(auth.logoutCalls, 1);
    });

    testWidgets('a short window scrolls the menu instead of overflowing', (
      tester,
    ) async {
      await _pump(
        tester,
        user: _user({..._manager, 'audit.view'}),
        size: const Size(1000, 360),
      );

      expect(tester.takeException(), isNull);
      expect(find.byKey(const Key('app-rail')), findsOneWidget);
    });

    testWidgets(
      'a medium window shows icons with small labels instead of the extended rail',
      (tester) async {
        await _pump(tester, user: _user(_cashier), size: const Size(1000, 800));

        expect(
          tester
              .widget<NavigationRail>(find.byKey(const Key('app-rail')))
              .extended,
          isFalse,
        );
      },
    );
  });

  group('phones', () {
    testWidgets('have no rail: the home screen is the menu', (tester) async {
      await _pump(tester, user: _user(_manager), size: const Size(420, 900));

      expect(find.byKey(const Key('app-rail')), findsNothing);
      expect(find.text('Hello, Minh'), findsOneWidget);
      expect(find.text('Point of sale'), findsOneWidget);
      expect(
        find.text('Categories'),
        findsOneWidget,
      ); // the catalog lists under Products
      expect(find.byKey(const Key('dashboard-card')), findsOneWidget);
      expect(find.byKey(const Key('dashboard-panel')), findsNothing);
    });
  });

  group('the wide home', () {
    const wide = Size(1400, 1000);

    testWidgets('shows the full dashboard to managers', (tester) async {
      await _pump(tester, user: _user(_manager), size: wide);

      expect(find.byKey(const Key('dashboard-panel')), findsOneWidget);
      expect(find.byKey(const Key('dashboard-card')), findsNothing);
      expect(
        tester
            .widget<Text>(
              find.descendant(
                of: find.byKey(const Key('kpi-revenue')),
                matching: find.text('47.800 ₫'),
              ),
            )
            .data,
        '47.800 ₫',
      );
      expect(
        find.text('29.900 ₫', findRichText: true),
        findsNothing,
      ); // average sits in a note, not a headline
      expect(find.textContaining('avg 29.900'), findsOneWidget);
      expect(find.text('sold 59.800 ₫ · returned 12.000 ₫'), findsOneWidget);
      expect(find.byKey(const Key('kpi-stock')), findsOneWidget);
      expect(
        find.byKey(const Key('bar-2026-10-08')),
        findsOneWidget,
      ); // last 7 days
      expect(find.text('Best sellers today'), findsOneWidget);
      expect(find.text('Coca-Cola · Can 330ml'), findsOneWidget);
      expect(find.text('1 products low on stock'), findsOneWidget);
      expect(find.text('1 deliveries waiting'), findsOneWidget);
      expect(find.text('1 orders cancelled today'), findsOneWidget);
    });

    testWidgets('managers of several stores can switch the dashboard store', (
      tester,
    ) async {
      final reports = FakeReports();
      final user = User(
        id: 1,
        name: 'Minh',
        email: 'm@x',
        permissions: _manager,
        stores: const [
          _store,
          UserStore(id: 2, name: 'Branch', code: 'BR'),
        ],
      );
      await _pump(tester, user: user, size: wide, reports: reports);
      expect(reports.lastDashboardStore, 1);

      await tester.tap(find.byKey(const Key('home-store')));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Branch').last);
      await tester.pumpAndSettle();
      expect(reports.lastDashboardStore, 2);
    });

    testWidgets('a single store shows no switcher', (tester) async {
      await _pump(tester, user: _user(_manager), size: wide);
      expect(find.byKey(const Key('home-store')), findsNothing);
    });

    testWidgets('shows shortcuts to everyone else, never the numbers', (
      tester,
    ) async {
      await _pump(tester, user: _user(_cashier), size: wide);

      expect(find.byKey(const Key('dashboard-panel')), findsNothing);
      expect(find.byKey(const ValueKey('shortcut-/pos')), findsOneWidget);
      expect(find.byKey(const ValueKey('shortcut-/reports')), findsNothing);
      await tester.tap(find.byKey(const ValueKey('shortcut-/customers')));
      await tester.pumpAndSettle();
      expect(find.byKey(const Key('page-customers')), findsOneWidget);
    });
  });

  testWidgets('a signed-out user gets no navigation', (tester) async {
    tester.view.physicalSize = const Size(1400, 900);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final router = GoRouter(
      routes: [
        ShellRoute(
          builder: (_, state, child) =>
              AppShell(location: state.uri.path, child: child),
          routes: [
            GoRoute(
              path: '/',
              builder: (_, _) => const Scaffold(body: Text('login-ish')),
            ),
          ],
        ),
      ],
    );
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          authRepositoryProvider.overrideWithValue(FakeAuthRepository()),
        ],
        child: MaterialApp.router(
          localizationsDelegates: AppLocalizations.localizationsDelegates,
          supportedLocales: AppLocalizations.supportedLocales,
          routerConfig: router,
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('app-rail')), findsNothing);
    expect(find.text('login-ish'), findsOneWidget);
  });
}
