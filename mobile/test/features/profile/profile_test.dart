import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/profile/data/profile_repository.dart';
import 'package:mobile/features/profile/presentation/profile_controller.dart';
import 'package:mobile/features/profile/presentation/profile_page.dart';

import '../auth/fakes.dart';
import 'package:mobile/l10n/app_localizations.dart';

class _FakeProfile implements ProfileRepository {
  final List<({String? name, String? email, String? current})> updates = [];
  final List<({String current, String password})> passwordChanges = [];
  ApiException? failNext;

  @override
  Future<User> update({
    String? name,
    String? email,
    String? currentPassword,
  }) async {
    final failure = failNext;
    if (failure != null) {
      failNext = null;
      throw failure;
    }
    updates.add((name: name, email: email, current: currentPassword));
    return User(
      id: 1,
      name: name ?? 'Minh',
      email: email ?? 'minh@shopflow.test',
      roles: const ['manager'],
      stores: const [UserStore(id: 1, name: 'Main', code: 'MAIN')],
    );
  }

  @override
  Future<void> changePassword({
    required String current,
    required String password,
    required String confirmation,
  }) async {
    final failure = failNext;
    if (failure != null) {
      failNext = null;
      throw failure;
    }
    passwordChanges.add((current: current, password: password));
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

Future<_FakeProfile> _pump(WidgetTester tester) async {
  final repo = _FakeProfile();
  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        profileRepositoryProvider.overrideWithValue(repo),
        authRepositoryProvider.overrideWithValue(
          FakeAuthRepository(
            restored: const User(
              id: 1,
              name: 'Minh',
              email: 'minh@shopflow.test',
              roles: ['manager'],
              stores: [UserStore(id: 1, name: 'Main', code: 'MAIN')],
            ),
          ),
        ),
      ],
      child: MaterialApp(
        localizationsDelegates: AppLocalizations.localizationsDelegates,
        supportedLocales: AppLocalizations.supportedLocales,
        home: ProfilePage(),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return repo;
}

void main() {
  testWidgets('shows who is signed in, with roles and stores', (tester) async {
    await _pump(tester);

    expect(find.text('Minh'), findsOneWidget);
    expect(find.text('minh@shopflow.test'), findsOneWidget);
    expect(find.text('Roles: manager'), findsOneWidget);
    expect(find.text('Stores: Main'), findsOneWidget);
  });

  testWidgets('the name changes without a password and the page follows', (
    tester,
  ) async {
    final repo = await _pump(tester);
    await tester.tap(find.byKey(const Key('profile-edit')));
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('profile-current-field')), findsNothing);
    await tester.enterText(
      find.byKey(const Key('profile-name-field')),
      'Minh Trần',
    );
    await tester.pump();
    await tester.tap(find.byKey(const Key('profile-save')));
    await tester.pumpAndSettle();

    expect(repo.updates.single.name, 'Minh Trần');
    expect(repo.updates.single.email, isNull); // unchanged, so not sent
    expect(find.text('Minh Trần'), findsOneWidget);
  });

  testWidgets('changing the email asks for the current password', (
    tester,
  ) async {
    final repo = await _pump(tester);
    await tester.tap(find.byKey(const Key('profile-edit')));
    await tester.pumpAndSettle();

    await tester.enterText(
      find.byKey(const Key('profile-email-field')),
      'new@shopflow.test',
    );
    await tester.pump();
    expect(find.byKey(const Key('profile-current-field')), findsOneWidget);
    expect(
      tester
          .widget<FilledButton>(find.byKey(const Key('profile-save')))
          .onPressed,
      isNull,
    ); // disabled until the password is typed

    await tester.enterText(
      find.byKey(const Key('profile-current-field')),
      'secret-1',
    );
    await tester.pump();
    await tester.tap(find.byKey(const Key('profile-save')));
    await tester.pumpAndSettle();

    expect(repo.updates.single.email, 'new@shopflow.test');
    expect(repo.updates.single.current, 'secret-1');
    expect(find.text('new@shopflow.test'), findsOneWidget);
  });

  testWidgets('a server error on the profile is shown in the dialog', (
    tester,
  ) async {
    final repo = await _pump(tester);
    repo.failNext = const ApiException(
      message: 'The given data was invalid.',
      statusCode: 422,
      errors: {
        'current_password': ['The password is incorrect.'],
      },
    );
    await tester.tap(find.byKey(const Key('profile-edit')));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const Key('profile-email-field')),
      'x@shopflow.test',
    );
    await tester.pump(); // the current-password field appears
    await tester.enterText(
      find.byKey(const Key('profile-current-field')),
      'nope',
    );
    await tester.pump();
    await tester.tap(find.byKey(const Key('profile-save')));
    await tester.pumpAndSettle();

    expect(find.text('The password is incorrect.'), findsOneWidget);
    expect(
      find.byKey(const Key('profile-save')),
      findsOneWidget,
    ); // the dialog stays open
  });

  testWidgets('the password is checked on the device, then sent', (
    tester,
  ) async {
    final repo = await _pump(tester);
    await tester.tap(find.byKey(const Key('profile-password')));
    await tester.pumpAndSettle();

    await tester.enterText(
      find.byKey(const Key('password-current')),
      'old-password',
    );
    await tester.enterText(find.byKey(const Key('password-new')), 'short');
    await tester.enterText(find.byKey(const Key('password-confirm')), 'short');
    await tester.pump();
    await tester.tap(find.byKey(const Key('password-save')));
    await tester.pump();
    expect(
      find.text('The new password needs at least 8 characters.'),
      findsOneWidget,
    );

    await tester.enterText(
      find.byKey(const Key('password-new')),
      'new-password-1',
    );
    await tester.enterText(
      find.byKey(const Key('password-confirm')),
      'different-1',
    );
    await tester.tap(find.byKey(const Key('password-save')));
    await tester.pump();
    expect(find.text('The two new passwords do not match.'), findsOneWidget);
    expect(repo.passwordChanges, isEmpty);

    await tester.enterText(
      find.byKey(const Key('password-confirm')),
      'new-password-1',
    );
    await tester.tap(find.byKey(const Key('password-save')));
    await tester.pumpAndSettle();

    expect(repo.passwordChanges.single.current, 'old-password');
    expect(repo.passwordChanges.single.password, 'new-password-1');
    expect(find.text('Password changed'), findsOneWidget);
  });

  testWidgets('a wrong current password is reported by the server', (
    tester,
  ) async {
    final repo = await _pump(tester);
    repo.failNext = const ApiException(
      message: 'The given data was invalid.',
      statusCode: 422,
      errors: {
        'current_password': ['The password is incorrect.'],
      },
    );
    await tester.tap(find.byKey(const Key('profile-password')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('password-current')), 'wrong');
    await tester.enterText(
      find.byKey(const Key('password-new')),
      'new-password-1',
    );
    await tester.enterText(
      find.byKey(const Key('password-confirm')),
      'new-password-1',
    );
    await tester.pump();
    await tester.tap(find.byKey(const Key('password-save')));
    await tester.pumpAndSettle();

    expect(find.text('The password is incorrect.'), findsOneWidget);
    expect(repo.passwordChanges, isEmpty);
  });
}
