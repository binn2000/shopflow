import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/cash/domain/cash_shift.dart';
import 'package:mobile/features/cash/presentation/cash_controller.dart';
import 'package:mobile/features/cash/presentation/cash_page.dart';

import '../auth/fakes.dart';
import 'package:mobile/l10n/app_localizations.dart';

CashShift shiftFixture({
  int id = 1,
  bool open = true,
  int expected = 560000,
  int? counted,
  int? difference,
  String? note,
  List<CashMovement> movements = const [],
}) => CashShift(
  id: id,
  code: 'SHF-00000$id',
  storeId: 1,
  isOpen: open,
  openedAt: DateTime(2026, 10, 14, 8),
  openingFloat: 500000,
  openedBy: 'Lan',
  closedAt: open ? null : DateTime(2026, 10, 14, 18),
  closedBy: open ? null : 'Lan',
  countedCash: counted,
  expectedCash: open ? null : expected,
  difference: difference,
  closeNote: note,
  summary: ShiftSummary(
    openingFloat: 500000,
    cashSales: 60000,
    cashCancellations: 0,
    cashReturns: 0,
    payIn: 0,
    payOut: 0,
    expectedCash: expected,
    ordersCount: 3,
    cardSales: 12000,
    bankTransferSales: 0,
  ),
  movements: movements,
);

class FakeCash implements CashRepository {
  CashShift? currentShift;
  List<CashShift> closed = [];
  final List<({int float, String? note})> opened = [];
  final List<({CashMovementType type, int amount, String reason})> movements =
      [];
  final List<({int counted, String? note})> closes = [];
  ApiException? failNext;

  void _maybeFail() {
    final failure = failNext;
    if (failure != null) {
      failNext = null;
      throw failure;
    }
  }

  @override
  Future<CashShift?> current(int storeId) async => currentShift;

  @override
  Future<Paginated<CashShift>> history(int storeId, {int page = 1}) async =>
      Paginated(
        items: closed,
        currentPage: 1,
        perPage: 20,
        total: closed.length,
        lastPage: 1,
      );

  @override
  Future<CashShift> shift(int storeId, int id) async =>
      closed.firstWhere((s) => s.id == id);

  @override
  Future<CashShift> open(int storeId, int openingFloat, {String? note}) async {
    _maybeFail();
    opened.add((float: openingFloat, note: note));
    return currentShift = shiftFixture(expected: openingFloat);
  }

  @override
  Future<CashShift> movement(
    int storeId,
    int shiftId, {
    required CashMovementType type,
    required int amount,
    required String reason,
  }) async {
    _maybeFail();
    movements.add((type: type, amount: amount, reason: reason));
    return currentShift = shiftFixture(
      expected:
          currentShift!.summary!.expectedCash +
          (type == CashMovementType.payIn ? amount : -amount),
      movements: [
        CashMovement(
          id: 1,
          type: type,
          amount: amount,
          reason: reason,
          createdAt: DateTime(2026, 10, 14, 10),
          createdBy: 'Lan',
        ),
      ],
    );
  }

  @override
  Future<CashShift> close(
    int storeId,
    int shiftId, {
    required int countedCash,
    String? note,
  }) async {
    _maybeFail();
    closes.add((counted: countedCash, note: note));
    currentShift = null;
    return shiftFixture(open: false);
  }
}

const _cashierPerms = {'cash.manage'};
const _managerPerms = {'cash.manage', 'cash.view'};

Future<FakeCash> _pump(
  WidgetTester tester, {
  Set<String> permissions = _cashierPerms,
  FakeCash? repo,
  Locale? locale,
}) async {
  tester.view.physicalSize = const Size(900, 1600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final cash = repo ?? FakeCash();
  final router = GoRouter(
    routes: [
      GoRoute(
        path: '/',
        builder: (_, _) => const CashPage(),
        routes: [
          GoRoute(
            path: 'cash/:storeId/:id',
            builder: (_, s) => ShiftDetailPage(
              storeId: int.parse(s.pathParameters['storeId']!),
              shiftId: int.parse(s.pathParameters['id']!),
            ),
          ),
        ],
      ),
    ],
  );
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        cashRepositoryProvider.overrideWithValue(cash),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: User(
              id: 1,
              name: 'Lan',
              email: 'lan@x',
              permissions: permissions,
              stores: const [UserStore(id: 1, name: 'Main', code: 'MAIN')],
            ),
          ),
        ),
      ],
      child: MaterialApp.router(
        locale: locale,
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        routerConfig: router,
      ),
    ),
  );
  await tester.pumpAndSettle();
  return cash;
}

void main() {
  testWidgets('the drawer speaks Vietnamese, dialogs included', (tester) async {
    await _pump(tester, locale: const Locale('vi'));
    expect(find.text('Két đang đóng'), findsOneWidget);
    await tester.tap(find.byKey(const Key('cash-open')));
    await tester.pumpAndSettle();
    expect(find.text('Mở két tiền'), findsOneWidget);
    expect(find.text('Mở'), findsOneWidget);
  });

  testWidgets('an open drawer is described in Vietnamese', (tester) async {
    final repo = FakeCash()..currentShift = shiftFixture();
    await _pump(tester, repo: repo, locale: const Locale('vi'));
    expect(find.text('Tiền đầu ca'), findsOneWidget);
    expect(find.text('Bán tiền mặt (tổng 3 đơn)'), findsOneWidget);
    await tester.tap(find.byKey(const Key('cash-close')));
    await tester.pumpAndSettle();
    expect(find.text('Đóng két tiền'), findsOneWidget);
    expect(find.textContaining('Dự kiến trong két: '), findsOneWidget);
  });

  testWidgets('a closed drawer is opened with the float', (tester) async {
    final cash = await _pump(tester);
    expect(find.byKey(const Key('cash-closed')), findsOneWidget);

    await tester.tap(find.byKey(const Key('cash-open')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('open-float')), '500000');
    await tester.pump();
    await tester.tap(find.byKey(const Key('open-confirm')));
    await tester.pumpAndSettle();

    expect(cash.opened.single.float, 500000);
    expect(find.byKey(const Key('cash-expected')), findsOneWidget);
    expect(find.byKey(const Key('cash-closed')), findsNothing);
  });

  testWidgets('an open drawer shows what it should hold and why', (
    tester,
  ) async {
    final repo = FakeCash()..currentShift = shiftFixture();
    await _pump(tester, repo: repo);

    expect(
      tester.widget<Text>(find.byKey(const Key('cash-expected'))).data,
      '560.000 ₫',
    );
    expect(find.text('Opening float'), findsOneWidget);
    expect(find.text('Cash sales (3 sales in all)'), findsOneWidget);
    expect(
      find.textContaining('Not in the drawer: card 12.000 ₫'),
      findsOneWidget,
    );
  });

  testWidgets(
    'cash in and out is recorded and a pay out above the drawer is stopped',
    (tester) async {
      final repo = FakeCash()..currentShift = shiftFixture(expected: 100000);
      await _pump(tester, repo: repo);

      await tester.tap(find.byKey(const Key('cash-movement')));
      await tester.pumpAndSettle();
      await tester.enterText(
        find.byKey(const Key('movement-amount')),
        '100001',
      );
      await tester.enterText(
        find.byKey(const Key('movement-reason')),
        'Bank deposit',
      );
      await tester.pump();
      await tester.tap(find.byKey(const Key('movement-save')));
      await tester.pump();
      expect(find.textContaining('you cannot take out more'), findsOneWidget);
      expect(repo.movements, isEmpty);

      await tester.enterText(find.byKey(const Key('movement-amount')), '40000');
      await tester.pump();
      await tester.tap(find.byKey(const Key('movement-save')));
      await tester.pumpAndSettle();

      expect(repo.movements.single.type, CashMovementType.payOut);
      expect(repo.movements.single.amount, 40000);
      expect(repo.movements.single.reason, 'Bank deposit');
      expect(
        tester.widget<Text>(find.byKey(const Key('cash-expected'))).data,
        '60.000 ₫',
      );
      expect(find.byKey(const ValueKey('movement-1')), findsOneWidget);
    },
  );

  testWidgets('closing: a difference needs a reason, an exact count does not', (
    tester,
  ) async {
    final repo = FakeCash()..currentShift = shiftFixture();
    await _pump(tester, repo: repo);
    await tester.tap(find.byKey(const Key('cash-close')));
    await tester.pumpAndSettle();
    expect(find.text('Expected in the drawer: 560.000 ₫'), findsOneWidget);
    FilledButton confirm() =>
        tester.widget<FilledButton>(find.byKey(const Key('close-confirm')));
    expect(confirm().onPressed, isNull);

    await tester.enterText(find.byKey(const Key('close-counted')), '556000');
    await tester.pump();
    expect(find.text('Short by 4.000 ₫'), findsOneWidget);
    expect(confirm().onPressed, isNull); // no reason yet
    await tester.enterText(
      find.byKey(const Key('close-note')),
      'Gave change from my pocket',
    );
    await tester.pump();
    await tester.tap(find.byKey(const Key('close-confirm')));
    await tester.pumpAndSettle();

    expect(repo.closes.single.counted, 556000);
    expect(repo.closes.single.note, 'Gave change from my pocket');
    expect(
      find.byKey(const Key('cash-closed')),
      findsOneWidget,
    ); // the drawer is closed again
  });

  testWidgets('an exact count closes without a note', (tester) async {
    final repo = FakeCash()..currentShift = shiftFixture();
    await _pump(tester, repo: repo);
    await tester.tap(find.byKey(const Key('cash-close')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('close-counted')), '560000');
    await tester.pump();
    expect(find.byKey(const Key('close-note')), findsNothing);
    await tester.tap(find.byKey(const Key('close-confirm')));
    await tester.pumpAndSettle();
    expect(repo.closes.single.counted, 560000);
  });

  testWidgets('a server refusal stays in the dialog', (tester) async {
    final repo = FakeCash()..currentShift = shiftFixture();
    await _pump(tester, repo: repo);
    repo.failNext = const ApiException(
      message: 'This shift is already closed.',
      statusCode: 409,
    );
    await tester.tap(find.byKey(const Key('cash-close')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('close-counted')), '560000');
    await tester.pump();
    await tester.tap(find.byKey(const Key('close-confirm')));
    await tester.pumpAndSettle();

    expect(find.text('This shift is already closed.'), findsOneWidget);
  });

  testWidgets(
    'managers see the history with every difference and can open a shift',
    (tester) async {
      final repo = FakeCash()
        ..closed = [
          shiftFixture(
            id: 2,
            open: false,
            expected: 524000,
            counted: 520000,
            difference: -4000,
            note: 'pocket',
          ),
          shiftFixture(
            id: 3,
            open: false,
            expected: 100000,
            counted: 100000,
            difference: 0,
          ),
        ];
      await _pump(tester, permissions: _managerPerms, repo: repo);

      expect(find.text('Short 4.000 ₫'), findsOneWidget);
      expect(find.text('Balanced'), findsOneWidget);
      await tester.tap(find.byKey(const ValueKey('shift-2')));
      await tester.pumpAndSettle();
      expect(
        tester.widget<Text>(find.byKey(const Key('shift-expected'))).data,
        '524.000 ₫',
      );
      expect(
        tester.widget<Text>(find.byKey(const Key('shift-counted'))).data,
        '520.000 ₫',
      );
      expect(find.text('Note: pocket'), findsOneWidget);
    },
  );

  testWidgets('cashiers do not see the history', (tester) async {
    final repo = FakeCash()
      ..closed = [shiftFixture(id: 2, open: false, difference: 0)];
    await _pump(tester, repo: repo);
    expect(find.text('Closed shifts'), findsNothing);
  });

  testWidgets('without cash.manage there is no way to open the drawer', (
    tester,
  ) async {
    await _pump(tester, permissions: const {'cash.view'});
    expect(find.byKey(const Key('cash-closed')), findsOneWidget);
    expect(find.byKey(const Key('cash-open')), findsNothing);
  });
}
