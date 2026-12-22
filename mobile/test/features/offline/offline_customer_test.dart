import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/features/customers/domain/customer.dart';
import 'package:mobile/features/customers/domain/customer_repository.dart';
import 'package:mobile/features/customers/presentation/customers_controller.dart';
import 'package:mobile/features/offline/data/offline_store.dart';
import 'package:mobile/features/offline/presentation/offline_providers.dart';
import 'package:mobile/features/pos/domain/cart.dart';
import 'package:mobile/features/pos/presentation/customer_picker_dialog.dart';
import 'package:mobile/l10n/app_localizations.dart';
import 'package:sembast/sembast_memory.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';

import '../auth/fakes.dart';

/// The server is out of reach.
class _NoNetwork implements CustomerRepository {
  @override
  dynamic noSuchMethod(Invocation invocation) =>
      Future<Never>.error(const ApiException(message: 'Cannot reach.'));
}

void main() {
  Future<SembastOfflineStore> memory() async => SembastOfflineStore(
    await newDatabaseFactoryMemory().openDatabase('customers.db'),
  );

  Future<List<Customer?>> open(
    WidgetTester tester,
    SembastOfflineStore store,
  ) async {
    final picked = <Customer?>[];
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          customerRepositoryProvider.overrideWithValue(_NoNetwork()),
          offlineStoreProvider.overrideWith((_) async => store),
          authRepositoryProvider.overrideWithValue(
            FakeAuthRepository(
              restored: const User(
                id: 1,
                name: 'C',
                email: 'c@x.vn',
                permissions: {'customers.view', 'customers.create'},
              ),
            ),
          ),
        ],
        child: MaterialApp(
          localizationsDelegates: AppLocalizations.localizationsDelegates,
          supportedLocales: AppLocalizations.supportedLocales,
          home: Builder(
            builder: (context) => TextButton(
              onPressed: () async => picked.add(
                await showDialog<Customer>(
                  context: context,
                  builder: (_) => const CustomerPickerDialog(),
                ),
              ),
              child: const Text('open'),
            ),
          ),
        ),
      ),
    );
    await tester.tap(find.text('open'));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const Key('customer-picker-search')),
      'x',
    );
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();
    return picked;
  }

  test('a pending customer travels as name and phone', () {
    const cart = Cart(
      saleKey: 'k',
      customer: Customer.pending(name: 'Lan', phone: '0912000111'),
    );
    expect(cart.customerJson(), {
      'customer_id': null,
      'new_customer': {'name': 'Lan', 'phone': '0912000111'},
    });
    expect(Customer.normalizePhone('+84 912-000-111'), '0912000111');
  });

  testWidgets('a new customer offline needs a real phone number', (
    tester,
  ) async {
    final store = (await tester.runAsync(memory))!;
    final picked = await open(tester, store);
    expect(find.byKey(const Key('customer-offline-note')), findsOneWidget);

    await tester.tap(find.text('New customer'));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const Key('offline-customer-name')),
      ' Lan ',
    );
    await tester.enterText(
      find.byKey(const Key('offline-customer-phone')),
      '12',
    );
    await tester.tap(find.byKey(const Key('offline-customer-save')));
    await tester.pumpAndSettle();
    expect(find.text('Enter a valid phone number'), findsOneWidget);

    await tester.enterText(
      find.byKey(const Key('offline-customer-phone')),
      '+84 912 000 111',
    );
    await tester.tap(find.byKey(const Key('offline-customer-save')));
    await tester.pumpAndSettle();

    expect(picked.single?.isPending, isTrue);
    expect((picked.single?.name, picked.single?.phone), ('Lan', '0912000111'));
  });
}
