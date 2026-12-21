import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../l10n/app_localizations.dart';

const _prefsKey = 'app_locale';

/// The language the user picked, or `null` = follow the device (falls back to English when the
/// device language is not supported). Stored in plain preferences: it is not a secret.
final localeProvider = NotifierProvider<LocaleController, Locale?>(
  LocaleController.new,
);

class LocaleController extends Notifier<Locale?> {
  @override
  Locale? build() {
    _restore();
    return null;
  }

  Future<void> _restore() async {
    try {
      final code = (await SharedPreferences.getInstance()).getString(_prefsKey);
      if (code != null && _isSupported(code) && state == null) {
        state = Locale(code);
      }
    } catch (_) {
      // Preferences unavailable: keep following the device language.
    }
  }

  /// `null` = follow the device.
  Future<void> select(Locale? locale) async {
    state = locale;
    try {
      final prefs = await SharedPreferences.getInstance();
      if (locale == null) {
        await prefs.remove(_prefsKey);
      } else {
        await prefs.setString(_prefsKey, locale.languageCode);
      }
    } catch (_) {
      // The choice still applies for this session.
    }
  }

  static bool _isSupported(String code) =>
      AppLocalizations.supportedLocales.any((l) => l.languageCode == code);
}

/// The locale sent to the API (`Accept-Language`): the user's choice, else the device language
/// when supported, else English.
String effectiveLanguageCode(Locale? chosen) {
  if (chosen != null) return chosen.languageCode;
  final device = WidgetsBinding.instance.platformDispatcher.locale.languageCode;
  return AppLocalizations.supportedLocales.any((l) => l.languageCode == device)
      ? device
      : 'en';
}

extension L10nContext on BuildContext {
  AppLocalizations get l10n => AppLocalizations.of(this);
}
