import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/audit/domain/audit_log.dart';
import 'package:mobile/features/audit/presentation/audit_controller.dart';
import 'package:mobile/features/audit/presentation/audit_page.dart';
import 'package:mobile/l10n/app_localizations.dart';

AuditEntry _entry(int id, {String event = 'order.cancelled'}) =>
    AuditEntry.fromJson({
      'id': id,
      'event': event,
      'summary': 'Cancelled order ORD-$id',
      'actor': {'id': 2, 'label': 'Mai (Manager)'},
      'store': {'id': 1, 'name': 'Main'},
      'subject': {'type': 'order', 'id': id},
      'old_values': {'status': 'completed'},
      'new_values': {'status': 'cancelled'},
      'context': {'reason': 'Wrong item'},
      'ip_address': '10.0.0.5',
      'created_at': '2026-10-09T03:00:00+00:00',
    });

class _Audit implements AuditRepository {
  final List<({String? query, String? event, int page})> calls = [];

  @override
  Future<Paginated<AuditEntry>> list({
    String? query,
    String? event,
    int page = 1,
  }) async {
    calls.add((query: query, event: event, page: page));
    return Paginated(
      items: [for (var i = 0; i < 2; i++) _entry(page * 10 + i)],
      currentPage: page,
      perPage: 2,
      total: 4,
      lastPage: 2,
    );
  }

  @override
  Future<List<AuditEventOption>> events() async => const [
    AuditEventOption('order.cancelled', 'Order cancelled'),
    AuditEventOption('user.login_failed', 'Failed sign-in'),
  ];
}

void main() {
  testWidgets('lists entries, filters, pages and shows the detail', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(800, 1000);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final repo = _Audit();
    await tester.pumpWidget(
      ProviderScope(
        overrides: [auditRepositoryProvider.overrideWithValue(repo)],
        child: MaterialApp(
          localizationsDelegates: AppLocalizations.localizationsDelegates,
          supportedLocales: AppLocalizations.supportedLocales,
          home: AuditPage(),
        ),
      ),
    );
    await tester.pumpAndSettle();

    // Page 2 loads by itself because the first page does not fill the window.
    expect(repo.calls.map((c) => c.page), [1, 2]);
    expect(find.text('Cancelled order ORD-10'), findsOneWidget);
    expect(find.textContaining('Mai (Manager) · Main'), findsNWidgets(4));

    await tester.tap(find.byKey(const ValueKey('audit-10')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('audit-detail')), findsOneWidget);
    expect(find.textContaining('"status": "cancelled"'), findsOneWidget);
    expect(find.text('IP 10.0.0.5'), findsOneWidget);
    await tester.tap(find.text('Close'));
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('audit-search')), 'ORD-11');
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();
    expect(repo.calls.last.query, 'ORD-11');

    await tester.tap(find.byKey(const Key('audit-event')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Failed sign-in').last);
    await tester.pumpAndSettle();
    expect(repo.calls.last.event, 'user.login_failed');
  });
}
