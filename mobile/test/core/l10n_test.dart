import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/l10n/locale_controller.dart';
import 'package:mobile/features/auth/presentation/login_page.dart';
import 'package:mobile/features/exports/domain/export_record.dart';
import 'package:mobile/features/orders/domain/order.dart';
import 'package:mobile/features/products/presentation/catalog_list_page.dart'
    show CatalogKind;
import 'package:mobile/features/staff/domain/staff.dart';
import 'package:mobile/features/pos/domain/payment_plan.dart';
import 'package:mobile/l10n/app_localizations.dart';
import 'package:mobile/l10n/app_localizations_en.dart';
import 'package:mobile/l10n/app_localizations_vi.dart';
import 'package:shared_preferences/shared_preferences.dart';

Map<String, dynamic> _arb(String name) =>
    jsonDecode(File('lib/l10n/$name.arb').readAsStringSync())
        as Map<String, dynamic>;

Set<String> _placeholders(String text) =>
    RegExp(r'\{(\w+)\}').allMatches(text).map((m) => m.group(1)!).toSet();

void main() {
  group('labels', () {
    final vi = AppLocalizationsVi();
    final en = AppLocalizationsEn();

    test('payment problems have a message in both languages', () {
      for (final issue in PaymentIssue.values) {
        expect(issue.message(en), issue.english);
        expect(issue.message(vi), isNot(issue.english));
      }
    });

    test('catalog kinds, roles and export labels are translated', () {
      expect(CatalogKind.brand.title(vi), 'Thương hiệu');
      expect(CatalogKind.unit.deleteTitle(en), 'Delete unit?');
      const role = RoleOption(name: 'cashier', label: 'Cashier');
      expect(role.localized(vi), 'Thu ngân');
      expect(
        const RoleOption(name: 'custom', label: 'Custom').localized(vi),
        'Custom',
      );
      expect(ExportKind.stock.localized(vi), 'Tồn kho');
      expect(ExportStatus.ready.localized(vi), 'Sẵn sàng');
    });

    test('payment methods and order statuses are translated', () {
      expect(PaymentMethod.cash.localized(vi), 'Tiền mặt');
      expect(PaymentMethod.bankTransfer.localized(en), 'Bank transfer');
      expect(OrderStatus.cancelled.localized(vi), 'Đã hủy');
      expect(OrderStatus.completed.localized(en), 'Completed');
    });
  });

  group('translation files', () {
    final en = _arb('app_en');
    final vi = _arb('app_vi');
    Iterable<String> keys(Map<String, dynamic> m) =>
        m.keys.where((k) => !k.startsWith('@'));

    test('Vietnamese has exactly the keys English has', () {
      expect(keys(vi).toSet(), keys(en).toSet());
    });

    test('every key uses the same placeholders in both languages', () {
      for (final k in keys(en)) {
        expect(
          _placeholders(vi[k] as String),
          _placeholders(en[k] as String),
          reason: 'placeholders of "$k" differ',
        );
      }
    });

    test('no translation is empty', () {
      for (final k in keys(vi)) {
        expect((vi[k] as String).trim(), isNotEmpty, reason: k);
      }
    });
  });

  group('language choice', () {
    setUp(() => SharedPreferences.setMockInitialValues({}));

    testWidgets('the login page follows the chosen language', (tester) async {
      final container = ProviderContainer();
      addTearDown(container.dispose);
      await container.read(localeProvider.notifier).select(const Locale('vi'));

      await tester.pumpWidget(
        UncontrolledProviderScope(
          container: container,
          child: Consumer(
            builder: (context, ref, _) => MaterialApp(
              locale: ref.watch(localeProvider),
              localizationsDelegates: AppLocalizations.localizationsDelegates,
              supportedLocales: AppLocalizations.supportedLocales,
              home: const LoginPage(),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text('Đăng nhập'), findsOneWidget);
      expect(find.text('Mật khẩu'), findsOneWidget);

      await container.read(localeProvider.notifier).select(const Locale('en'));
      await tester.pumpAndSettle();
      expect(find.text('Sign in'), findsOneWidget);
    });

    test('the choice is remembered and sent to the API', () async {
      final container = ProviderContainer();
      addTearDown(container.dispose);
      await container.read(localeProvider.notifier).select(const Locale('vi'));
      expect(
        (await SharedPreferences.getInstance()).getString('app_locale'),
        'vi',
      );
      expect(effectiveLanguageCode(container.read(localeProvider)), 'vi');
      expect(effectiveLanguageCode(const Locale('en')), 'en');
    });
  });
}
