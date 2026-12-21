import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../features/auth/presentation/auth_controller.dart';
import '../../features/notifications/presentation/notifications_controller.dart';
import 'breakpoints.dart';
import 'nav_destinations.dart';
import '../../core/l10n/locale_controller.dart';

/// Frame around every staff screen (TASK-037). On wide screens (web, tablets, desktop) a navigation rail with
/// the sections the user may open sits on the left and ordinary pages get a centred column; on phones the
/// page is shown as it is (the home screen is the menu). The POS keeps the full width.
class AppShell extends ConsumerWidget {
  const AppShell({super.key, required this.location, required this.child});

  final String location;
  final Widget child;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).valueOrNull;
    if (user == null) return child;

    return LayoutBuilder(
      builder: (context, constraints) {
        if (!isWideWidth(constraints.maxWidth)) return child;

        final destinations = destinationsFor(user);
        final selected = destinations.indexWhere((d) => d.matches(location));
        final fullWidth = location == '/pos' || location.startsWith('/pos/');

        return Scaffold(
          body: Row(
            children: [
              _Rail(
                destinations: destinations,
                selected: selected < 0 ? null : selected,
                extended: constraints.maxWidth >= kExtendedRailBreakpoint,
                userName: user.name,
              ),
              const VerticalDivider(width: 1),
              Expanded(
                child: fullWidth
                    ? child
                    : Align(
                        alignment: Alignment.topCenter,
                        child: ConstrainedBox(
                          constraints: const BoxConstraints(
                            maxWidth: kMaxContentWidth,
                          ),
                          child: child,
                        ),
                      ),
              ),
            ],
          ),
        );
      },
    );
  }
}

class _Rail extends ConsumerWidget {
  const _Rail({
    required this.destinations,
    required this.selected,
    required this.extended,
    required this.userName,
  });

  final List<NavDestination> destinations;
  final int? selected;
  final bool extended;
  final String userName;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final unread = ref.watch(unreadCountProvider).valueOrNull ?? 0;

    Widget icon(NavDestination d) => d.path == notificationsPath
        ? Badge(
            isLabelVisible: unread > 0,
            label: Text('$unread'),
            child: Icon(d.icon),
          )
        : Icon(d.icon);

    // The rail itself does not scroll: this wrapper lets a long menu scroll on short windows.
    return LayoutBuilder(
      builder: (context, constraints) => SingleChildScrollView(
        child: ConstrainedBox(
          constraints: BoxConstraints(minHeight: constraints.maxHeight),
          child: IntrinsicHeight(
            child: NavigationRail(
              key: const Key('app-rail'),
              extended: extended,
              selectedIndex: selected,
              labelType: extended
                  ? NavigationRailLabelType.none
                  : NavigationRailLabelType.all,
              onDestinationSelected: (i) => context.go(destinations[i].path),
              leading: Padding(
                padding: const EdgeInsets.symmetric(vertical: 12),
                child: Text(
                  'ShopFlow',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
              ),
              trailing: Expanded(
                child: Align(
                  alignment: Alignment.bottomCenter,
                  child: Padding(
                    padding: const EdgeInsets.only(bottom: 16),
                    child: IconButton(
                      key: const Key('rail-sign-out'),
                      tooltip: context.l10n.shellSignOut(userName),
                      icon: const Icon(Icons.logout),
                      onPressed: () =>
                          ref.read(authControllerProvider.notifier).logout(),
                    ),
                  ),
                ),
              ),
              destinations: [
                for (final d in destinations)
                  NavigationRailDestination(
                    icon: icon(d),
                    label: Text(d.label(context.l10n)),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
