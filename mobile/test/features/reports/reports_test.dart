import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/dashboard/presentation/home_page.dart';
import 'package:mobile/features/reports/domain/reports.dart';
import 'package:mobile/features/notifications/presentation/notifications_controller.dart';
import 'package:mobile/features/reports/presentation/reports_controller.dart';
import 'package:mobile/features/reports/presentation/reports_page.dart';

import '../../support/fakes.dart';
import '../auth/fakes.dart';
import 'report_fixtures.dart';
import 'package:mobile/l10n/app_localizations.dart';

const _store = UserStore(id: 1, name: 'Main', code: 'MAIN');

Future<FakeReports> _pumpHome(
  WidgetTester tester,
  Set<String> permissions,
) async {
  tester.view.physicalSize = const Size(
    600,
    1400,
  ); // a phone: the wide home is covered by app_shell_test
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final repo = FakeReports();
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        reportRepositoryProvider.overrideWithValue(repo),
        notificationRepositoryProvider.overrideWithValue(
          FakeNotificationRepository(),
        ),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: User(
              id: 1,
              name: 'Minh',
              email: 'm@x',
              permissions: permissions,
              stores: const [_store],
            ),
          ),
        ),
      ],
      child: MaterialApp(
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        home: HomePage(),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return repo;
}

Future<FakeReports> _pumpReports(WidgetTester tester, {Locale? locale}) async {
  tester.view.physicalSize = const Size(900, 1600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final repo = FakeReports();
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        reportRepositoryProvider.overrideWithValue(repo),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: const User(
              id: 1,
              name: 'Minh',
              email: 'm@x',
              permissions: {'reports.view'},
              stores: [_store],
            ),
          ),
        ),
      ],
      child: MaterialApp(
        locale: locale,
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        home: ReportsPage(),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return repo;
}

void main() {
  test('Dashboard and report payloads parse', () {
    final d = Dashboard.fromJson(dashboardJson());
    expect(d.today.revenue, 59800);
    expect(d.today.averageOrderValue, 29900);
    expect(d.stock.valueAtCost, 1365000);

    final s = SalesReport.fromJson(salesJson());
    expect(s.topProducts.first.name, 'Coca-Cola · Can 330ml');
    expect(s.topProducts.last.name, 'Milk');
    expect(s.summary.costMissingLines, 1);
    expect(s.byCashier.single.name, 'An');
  });

  testWidgets('managers see today on the home page and can open reports', (
    tester,
  ) async {
    await _pumpHome(tester, {'reports.view'});

    expect(find.byKey(const Key('dashboard-card')), findsOneWidget);
    // What the shop kept: 59.800 sold − 12.000 returned.
    expect(find.text('47.800 ₫'), findsOneWidget);
    expect(find.text('Sold 59.800 ₫ · returned 12.000 ₫'), findsOneWidget);
    expect(find.text('2 orders · average 29.900 ₫'), findsOneWidget);
    expect(find.text('1 low stock'), findsOneWidget);
    expect(find.text('1 deliveries waiting'), findsOneWidget);
    expect(find.text('Reports'), findsOneWidget);
  });

  testWidgets('users without reports.view see no sales figures', (
    tester,
  ) async {
    await _pumpHome(tester, {'orders.create'});

    expect(find.byKey(const Key('dashboard-card')), findsNothing);
    expect(find.text('Reports'), findsNothing);
    expect(find.text('Point of sale'), findsOneWidget);
  });

  testWidgets(
    'sales tab covers the last 7 days by default and shows the figures',
    (tester) async {
      final repo = await _pumpReports(tester);

      final today = DateTime.now();
      final expectedTo = DateTime(today.year, today.month, today.day);
      expect(repo.lastTo, expectedTo);
      expect(repo.lastFrom, expectedTo.subtract(const Duration(days: 6)));

      expect(find.text('59.800 ₫'), findsWidgets);
      expect(find.text('34.800 ₫'), findsOneWidget); // Coca-Cola revenue
      expect(find.text('Coca-Cola · Can 330ml'), findsOneWidget);
      expect(find.text('An'), findsOneWidget);
      expect(find.text('Cash'), findsOneWidget);
      // Customer returns are shown on their own, next to what they do to revenue and profit.
      expect(find.text('1 · 12.000 ₫'), findsOneWidget);
      expect(find.text('Revenue after returns'), findsOneWidget);
      expect(find.text('47.800 ₫'), findsOneWidget);
      expect(find.text('15.537 ₫'), findsOneWidget);
      expect(
        find.textContaining('lines were sold before a cost price was set'),
        findsOneWidget,
      );
    },
  );

  testWidgets('reports speak Vietnamese on every tab', (tester) async {
    await _pumpReports(tester, locale: const Locale('vi'));
    expect(find.text('Báo cáo'), findsOneWidget);
    expect(find.text('Doanh thu'), findsOneWidget);
    expect(find.text('Lợi nhuận gộp'), findsOneWidget);
    expect(find.text('Theo ngày'), findsOneWidget);

    await tester.tap(find.text('Tồn kho'));
    await tester.pumpAndSettle();
    expect(find.text('Giá trị tồn kho (giá vốn)'), findsOneWidget);
    expect(find.text('Sắp hết hàng'), findsWidgets);
  });

  testWidgets('purchases and stock tabs show their own figures', (
    tester,
  ) async {
    await _pumpReports(tester);

    await tester.tap(find.text('Purchases'));
    await tester.pumpAndSettle();
    expect(find.text('28.000 ₫'), findsWidgets);
    expect(find.text('42.000 ₫'), findsOneWidget); // still expected
    expect(find.text('Coca-Cola VN'), findsOneWidget);

    await tester.tap(find.text('Stock'));
    await tester.pumpAndSettle();
    expect(find.text('1.365.000 ₫'), findsOneWidget);
    expect(find.text('Milk'), findsOneWidget);
    expect(find.text('4 / 10'), findsOneWidget);
    expect(
      find.textContaining('products in stock have no cost price'),
      findsOneWidget,
    );
    // The date range does not apply to stock.
    expect(
      tester
          .widget<OutlinedButton>(find.byKey(const Key('report-range')))
          .onPressed,
      isNull,
    );
  });
}
