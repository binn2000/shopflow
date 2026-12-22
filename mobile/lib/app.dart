import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'core/l10n/locale_controller.dart';
import 'core/router/app_router.dart';
import 'l10n/app_localizations.dart';
import 'features/notifications/presentation/notifications_controller.dart';
import 'features/offline/presentation/offline_controller.dart';
import 'features/realtime/presentation/realtime_controller.dart';

/// Lets the app show a toast for a live notification from anywhere.
final rootMessengerKey = GlobalKey<ScaffoldMessengerState>();

class ShopFlowApp extends ConsumerWidget {
  const ShopFlowApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    ref.watch(realtimeControllerProvider); // live updates while signed in
    ref.watch(
      offlineControllerProvider,
    ); // retries sales rung up offline while signed in
    ref.listen(latestNotificationProvider, (_, n) {
      if (n == null) return;
      rootMessengerKey.currentState
        ?..hideCurrentSnackBar()
        ..showSnackBar(
          SnackBar(
            content: Text(n.title),
            duration: const Duration(seconds: 4),
          ),
        );
    });
    return MaterialApp.router(
      scaffoldMessengerKey: rootMessengerKey,
      title: 'ShopFlow',
      locale: ref.watch(localeProvider),
      localizationsDelegates: AppLocalizations.localizationsDelegates,
      supportedLocales: AppLocalizations.supportedLocales,
      theme: ThemeData(colorSchemeSeed: Colors.indigo, useMaterial3: true),
      routerConfig: ref.watch(appRouterProvider),
    );
  }
}
