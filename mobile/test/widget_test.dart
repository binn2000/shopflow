import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/app.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/notifications/presentation/notifications_controller.dart';
import 'package:mobile/features/realtime/presentation/realtime_controller.dart';

import 'features/auth/fakes.dart';
import 'support/fakes.dart';

Widget _app(FakeAuthRepository repo) => ProviderScope(
  overrides: [
    authRepositoryProvider.overrideWithValue(repo),
    // No network in widget tests: realtime stays off, the bell has nothing unread.
    realtimeRepositoryProvider.overrideWithValue(FakeRealtimeRepository()),
    notificationRepositoryProvider.overrideWithValue(
      FakeNotificationRepository(),
    ),
  ],
  child: const ShopFlowApp(),
);

void main() {
  testWidgets('signed-out user sees the login page', (tester) async {
    await tester.pumpWidget(_app(FakeAuthRepository()));
    await tester.pumpAndSettle();
    expect(find.text('Sign in'), findsOneWidget);
  });

  testWidgets('restored session goes straight to home', (tester) async {
    await tester.pumpWidget(_app(FakeAuthRepository(restored: testUser)));
    await tester.pumpAndSettle();
    expect(find.text('Hello, Dev Admin'), findsOneWidget);
  });

  testWidgets('wrong password shows the API message', (tester) async {
    await tester.pumpWidget(_app(FakeAuthRepository()));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('email')), 'a@b.c');
    await tester.enterText(find.byKey(const Key('password')), 'bad');
    await tester.tap(find.text('Sign in'));
    await tester.pumpAndSettle();
    expect(find.text('Unauthenticated.'), findsOneWidget);
  });

  testWidgets('login then logout round trip', (tester) async {
    final repo = FakeAuthRepository();
    await tester.pumpWidget(_app(repo));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const Key('email')),
      'admin@shopflow.test',
    );
    await tester.enterText(find.byKey(const Key('password')), 'password');
    await tester.tap(find.text('Sign in'));
    await tester.pumpAndSettle();
    expect(find.text('Hello, Dev Admin'), findsOneWidget);

    await tester.tap(find.byTooltip('Sign out'));
    await tester.pumpAndSettle();
    expect(find.text('Sign in'), findsOneWidget);
    expect(repo.logoutCalls, 1);
  });

  testWidgets('form validation blocks empty submit', (tester) async {
    await tester.pumpWidget(_app(FakeAuthRepository()));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Sign in'));
    await tester.pump();
    expect(find.text('Enter a valid email'), findsOneWidget);
    expect(find.text('Enter your password'), findsOneWidget);
  });
}
