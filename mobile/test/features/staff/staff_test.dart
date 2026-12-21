import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/paginated.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/staff/domain/staff.dart';
import 'package:mobile/features/staff/presentation/staff_controller.dart';
import 'package:mobile/features/staff/presentation/staff_page.dart';

import '../auth/fakes.dart';
import 'package:mobile/l10n/app_localizations.dart';

const _cashierRole = RoleOption(name: 'cashier', label: 'Cashier');
const _warehouseRole = RoleOption(name: 'warehouse', label: 'Warehouse');
const _ownerRole = RoleOption(name: 'owner', label: 'Owner');
const _main = StoreOption(id: 1, name: 'Main', code: 'MAIN');

class _FakeStaff implements StaffRepository {
  List<StaffMember> members = const [
    StaffMember(
      id: 1,
      name: 'Minh Owner',
      email: 'owner@shopflow.test',
      isActive: true,
      roles: [_ownerRole],
      stores: [],
      accessAll: true,
    ),
    StaffMember(
      id: 2,
      name: 'Lan Cashier',
      email: 'lan@shopflow.test',
      isActive: true,
      roles: [_cashierRole],
      stores: [_main],
    ),
    StaffMember(
      id: 3,
      name: 'Hùng Warehouse',
      email: 'hung@shopflow.test',
      isActive: false,
      roles: [_warehouseRole],
      stores: [_main],
    ),
  ];
  final List<({String? query, String? role})> listCalls = [];
  final List<StaffInput> created = [];
  final List<({int id, StaffInput input})> updated = [];
  final List<int> deleted = [];
  ApiException? failNext;

  @override
  Future<Paginated<StaffMember>> list({
    String? query,
    String? role,
    int page = 1,
  }) async {
    listCalls.add((query: query, role: role));
    final q = (query ?? '').toLowerCase();
    final rows = members
        .where((m) => m.name.toLowerCase().contains(q) || m.email.contains(q))
        .where((m) => role == null || m.roles.any((r) => r.name == role))
        .toList();
    return Paginated(
      items: rows,
      currentPage: 1,
      perPage: 30,
      total: rows.length,
      lastPage: 1,
    );
  }

  @override
  Future<List<RoleOption>> roles() async => const [
    _ownerRole,
    _cashierRole,
    _warehouseRole,
  ];

  void _maybeFail() {
    final failure = failNext;
    if (failure != null) {
      failNext = null;
      throw failure;
    }
  }

  @override
  Future<StaffMember> create(StaffInput input) async {
    _maybeFail();
    created.add(input);
    return StaffMember(
      id: 9,
      name: input.name,
      email: input.email,
      isActive: true,
      roles: [for (final r in input.roles) RoleOption(name: r, label: r)],
      stores: const [],
    );
  }

  @override
  Future<StaffMember> update(int id, StaffInput input) async {
    _maybeFail();
    updated.add((id: id, input: input));
    return members.firstWhere((m) => m.id == id);
  }

  @override
  Future<void> delete(int id) async {
    _maybeFail();
    deleted.add(id);
  }
}

Future<_FakeStaff> _pump(
  WidgetTester tester, {
  Set<String> permissions = const {'users.view', 'users.manage'},
  Locale? locale,
}) async {
  tester.view.physicalSize = const Size(900, 1400);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final repo = _FakeStaff();
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        staffRepositoryProvider.overrideWithValue(repo),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: User(
              id: 1,
              name: 'Minh Owner',
              email: 'owner@shopflow.test',
              permissions: permissions,
              stores: const [UserStore(id: 1, name: 'Main', code: 'MAIN')],
            ),
          ),
        ),
      ],
      child: MaterialApp(
        locale: locale,
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        home: StaffPage(),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return repo;
}

void main() {
  testWidgets('staff list and form speak Vietnamese', (tester) async {
    await _pump(tester, locale: const Locale('vi'));
    expect(find.text('Nhân viên'), findsOneWidget);
    expect(find.text('lan@shopflow.test · Thu ngân · Main'), findsOneWidget);
    expect(
      find.text('owner@shopflow.test · Chủ cửa hàng · mọi cửa hàng'),
      findsOneWidget,
    );
    expect(find.text('Ngừng bán'), findsOneWidget); // inactive chip
  });

  testWidgets('lists staff with roles, stores and who is inactive', (
    tester,
  ) async {
    await _pump(tester);

    expect(find.text('Lan Cashier'), findsOneWidget);
    expect(find.text('lan@shopflow.test · Cashier · Main'), findsOneWidget);
    expect(
      find.text('owner@shopflow.test · Owner · all stores'),
      findsOneWidget,
    );
    expect(
      find.byKey(const Key('staff-inactive')),
      findsOneWidget,
    ); // only Hùng
  });

  testWidgets('search and the role chips filter through the server', (
    tester,
  ) async {
    final repo = await _pump(tester);

    await tester.enterText(find.byKey(const Key('staff-search')), 'lan');
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();
    expect(repo.listCalls.last.query, 'lan');
    expect(find.text('Lan Cashier'), findsOneWidget);
    expect(find.text('Hùng Warehouse'), findsNothing);

    await tester.tap(find.byKey(const ValueKey('staff-filter-warehouse')));
    await tester.pumpAndSettle();
    expect(repo.listCalls.last.role, 'warehouse');
  });

  testWidgets('a new user needs name, email, password and a role', (
    tester,
  ) async {
    final repo = await _pump(tester);
    await tester.tap(find.byKey(const Key('staff-new')));
    await tester.pumpAndSettle();
    FilledButton save() =>
        tester.widget<FilledButton>(find.byKey(const Key('staff-save')));
    expect(save().onPressed, isNull);

    await tester.enterText(find.byKey(const Key('staff-name')), 'Lê Cường');
    await tester.enterText(
      find.byKey(const Key('staff-email')),
      'cuong@shopflow.test',
    );
    await tester.enterText(
      find.byKey(const Key('staff-password')),
      'secret-pass-1',
    );
    await tester.pump();
    expect(save().onPressed, isNull); // still no role
    await tester.tap(find.byKey(const ValueKey('staff-role-cashier')));
    await tester.tap(find.byKey(const ValueKey('staff-store-1')));
    await tester.pump();
    await tester.tap(find.byKey(const Key('staff-save')));
    await tester.pumpAndSettle();

    final input = repo.created.single;
    expect(input.toJson(), {
      'name': 'Lê Cường',
      'email': 'cuong@shopflow.test',
      'password': 'secret-pass-1',
      'roles': ['cashier'],
      'store_ids': [1],
    });
  });

  testWidgets(
    'a server rule on the form (duplicate email) is shown on the field',
    (tester) async {
      final repo = await _pump(tester);
      repo.failNext = const ApiException(
        message: 'The given data was invalid.',
        statusCode: 422,
        errors: {
          'email': ['The email has already been taken.'],
        },
      );
      await tester.tap(find.byKey(const Key('staff-new')));
      await tester.pumpAndSettle();
      await tester.enterText(find.byKey(const Key('staff-name')), 'Dup');
      await tester.enterText(
        find.byKey(const Key('staff-email')),
        'lan@shopflow.test',
      );
      await tester.enterText(
        find.byKey(const Key('staff-password')),
        'secret-pass-1',
      );
      await tester.tap(find.byKey(const ValueKey('staff-role-cashier')));
      await tester.pump();
      await tester.tap(find.byKey(const Key('staff-save')));
      await tester.pumpAndSettle();

      expect(find.text('The email has already been taken.'), findsOneWidget);
      expect(repo.created, isEmpty);
    },
  );

  testWidgets('editing keeps the roles and a blank password is not sent', (
    tester,
  ) async {
    final repo = await _pump(tester);
    await tester.tap(find.byKey(const ValueKey('staff-2')));
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('staff-name')), 'Lan Nguyễn');
    await tester.tap(find.byKey(const ValueKey('staff-role-warehouse')));
    await tester.tap(find.byKey(const Key('staff-active')));
    await tester.pump();
    await tester.tap(find.byKey(const Key('staff-save')));
    await tester.pumpAndSettle();

    final call = repo.updated.single;
    expect(call.id, 2);
    expect(call.input.toJson(), {
      'name': 'Lan Nguyễn',
      'email': 'lan@shopflow.test',
      'roles': ['cashier', 'warehouse'],
      'store_ids': [1],
      'is_active': false,
    }); // no password key
  });

  testWidgets('deactivate and delete from the row menu', (tester) async {
    final repo = await _pump(tester);

    await tester.tap(find.byKey(const ValueKey('staff-menu-2')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Deactivate'));
    await tester.pumpAndSettle();
    expect(repo.updated.single.input.isActive, false);
    expect(find.text('Lan Cashier was deactivated'), findsOneWidget);
    await tester.pump(const Duration(seconds: 6)); // the message goes away
    await tester.pumpAndSettle();

    repo.failNext = const ApiException(
      message:
          'This user has history (sales, receipts or documents). Deactivate the account instead.',
      statusCode: 409,
    );
    await tester.tap(find.byKey(const ValueKey('staff-menu-3')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Delete'));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('staff-delete-confirm')));
    await tester.pumpAndSettle();
    expect(find.textContaining('has history'), findsOneWidget);
    expect(repo.deleted, isEmpty);

    await tester.tap(find.byKey(const ValueKey('staff-menu-3')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Delete'));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('staff-delete-confirm')));
    await tester.pumpAndSettle();
    expect(repo.deleted, [3]);
  });

  testWidgets(
    'you cannot act on your own row, and view-only users get no buttons',
    (tester) async {
      await _pump(tester);
      expect(
        find.byKey(const ValueKey('staff-menu-1')),
        findsNothing,
      ); // yourself
      expect(find.byKey(const ValueKey('staff-menu-2')), findsOneWidget);
    },
  );

  testWidgets('users.view alone can look but not change anything', (
    tester,
  ) async {
    await _pump(tester, permissions: const {'users.view'});
    expect(find.text('Lan Cashier'), findsOneWidget);
    expect(find.byKey(const Key('staff-new')), findsNothing);
    expect(find.byKey(const ValueKey('staff-menu-2')), findsNothing);
  });
}
