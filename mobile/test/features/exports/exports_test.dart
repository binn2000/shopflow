import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/exports/domain/export_record.dart';
import 'package:mobile/features/exports/presentation/exports_controller.dart';
import 'package:mobile/features/exports/presentation/exports_page.dart';
import 'package:mobile/features/reports/presentation/reports_controller.dart';
import 'package:mobile/features/reports/presentation/reports_page.dart';

import '../../support/fakes.dart';
import '../auth/fakes.dart';
import '../reports/report_fixtures.dart';
import 'package:mobile/l10n/app_localizations.dart';

class _Opened {
  final List<Uri> urls = [];
  bool result = true;
  Future<bool> call(Uri url) async {
    urls.add(url);
    return result;
  }
}

Future<(FakeExportRepository, _Opened)> _pumpExports(
  WidgetTester tester,
  List<ExportRecord> items,
) async {
  final repo = FakeExportRepository(items);
  final opened = _Opened();
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        exportRepositoryProvider.overrideWithValue(repo),
        exportOpenerProvider.overrideWithValue(opened.call),
      ],
      child: MaterialApp(
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        home: ExportsPage(),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return (repo, opened);
}

void main() {
  test('ExportRecord and ExportLink parse the API shape', () {
    final r = ExportRecord.fromJson({
      'id': 5,
      'type': 'orders',
      'type_label': 'Orders',
      'status': 'ready',
      'store': {'id': 1, 'name': 'Main', 'code': 'MAIN'},
      'from': '2026-10-01',
      'to': '2026-10-08',
      'file_name': 'orders-MAIN-2026-10-01_2026-10-08.csv',
      'rows': 3,
      'size': 512,
      'error': null,
      'downloadable': true,
      'created_at': '2026-10-08T09:30:00+07:00',
    });
    expect(r.status, ExportStatus.ready);
    expect(r.downloadable, isTrue);
    expect(ExportStatus.parse('nonsense'), ExportStatus.pending);

    final l = ExportLink.fromJson({
      'url': 'http://h/x?signature=1',
      'file_name': 'a.csv',
      'expires_at': 'x',
    });
    expect(l.url.queryParameters['signature'], '1');
  });

  testWidgets('lists exports with their state', (tester) async {
    await _pumpExports(tester, [
      exportRecord(1),
      exportRecord(
        2,
        type: 'Orders',
        status: ExportStatus.pending,
        downloadable: false,
      ),
      exportRecord(
        3,
        type: 'Orders',
        status: ExportStatus.failed,
        downloadable: false,
        error: 'This export is too large. Choose a shorter period.',
      ),
    ]);

    expect(find.textContaining('Ready · 12 rows · 2.0 KB'), findsOneWidget);
    expect(find.textContaining('Waiting'), findsOneWidget);
    expect(find.textContaining('This export is too large'), findsOneWidget);
  });

  testWidgets('tapping a ready export opens a fresh signed link', (
    tester,
  ) async {
    final (repo, opened) = await _pumpExports(tester, [exportRecord(1)]);

    await tester.tap(find.byKey(const ValueKey('export-1')));
    await tester.pumpAndSettle();

    expect(repo.linkRequests, [1]);
    expect(opened.urls.single.path, '/api/v1/exports/1/download');
    expect(opened.urls.single.queryParameters['signature'], 'abc');
  });

  testWidgets('exports that are not ready cannot be opened', (tester) async {
    final (repo, opened) = await _pumpExports(tester, [
      exportRecord(2, status: ExportStatus.pending, downloadable: false),
    ]);

    await tester.tap(find.byKey(const ValueKey('export-2')));
    await tester.pumpAndSettle();

    expect(repo.linkRequests, isEmpty);
    expect(opened.urls, isEmpty);
  });

  testWidgets('an expired export explains itself instead of failing silently', (
    tester,
  ) async {
    final (repo, opened) = await _pumpExports(tester, [exportRecord(1)]);
    repo.linkError = const ApiException(
      message: 'This export has expired.',
      statusCode: 409,
    );

    await tester.tap(find.byKey(const ValueKey('export-1')));
    await tester.pumpAndSettle();

    expect(find.text('This export has expired.'), findsOneWidget);
    expect(opened.urls, isEmpty);
  });

  testWidgets('empty state', (tester) async {
    await _pumpExports(tester, []);
    expect(find.textContaining('No exports yet'), findsOneWidget);
  });

  group('requesting from the reports page', () {
    Future<FakeExportRepository> pump(WidgetTester tester) async {
      tester.view.physicalSize = const Size(900, 1600);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final exports = FakeExportRepository();
      await tester.pumpWidget(
        ProviderScope(
          overrides: [
            reportRepositoryProvider.overrideWithValue(FakeReports()),
            exportRepositoryProvider.overrideWithValue(exports),
            authRepositoryProvider.overrideWithValue(
              FakeAuthRepository(
                restored: const User(
                  id: 1,
                  name: 'M',
                  email: 'm@x',
                  permissions: {'reports.view'},
                  stores: [UserStore(id: 1, name: 'Main', code: 'MAIN')],
                ),
              ),
            ),
          ],
          child: MaterialApp(
            localizationsDelegates: AppLocalizations.localizationsDelegates,
            supportedLocales: AppLocalizations.supportedLocales,
            home: ReportsPage(),
          ),
        ),
      );
      await tester.pumpAndSettle();
      return exports;
    }

    testWidgets('the export button queues what the current tab shows', (
      tester,
    ) async {
      final exports = await pump(tester);

      await tester.tap(find.byKey(const Key('report-export')));
      await tester.pumpAndSettle();
      expect(exports.requests.last.$2, ExportKind.orders);
      expect(exports.requests.last.$1, 1);
      final now = DateTime.now();
      final today = DateTime(now.year, now.month, now.day);
      expect(exports.requests.last.$4, today);
      expect(exports.requests.last.$3, today.subtract(const Duration(days: 6)));
      expect(find.textContaining('Export queued'), findsOneWidget);

      await tester.tap(find.text('Purchases'));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('report-export')));
      await tester.pumpAndSettle();
      expect(exports.requests.last.$2, ExportKind.purchaseOrders);

      await tester.tap(find.text('Stock'));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('report-export')));
      await tester.pumpAndSettle();
      expect(exports.requests.last.$2, ExportKind.stock);
      expect(exports.requests, hasLength(3));
    });

    testWidgets('a refused request shows the server message', (tester) async {
      final exports = await pump(tester);
      exports.requestError = const ApiException(
        message: 'The given data was invalid.',
        statusCode: 422,
      );

      await tester.tap(find.byKey(const Key('report-export')));
      await tester.pumpAndSettle();

      expect(find.text('The given data was invalid.'), findsOneWidget);
      expect(exports.requests, isEmpty);
    });
  });
}
