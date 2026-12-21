import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../shared/layout/breakpoints.dart';
import '../../../shared/layout/nav_destinations.dart';
import '../../auth/domain/user.dart';
import '../../auth/presentation/auth_controller.dart';
import '../../notifications/presentation/notifications_controller.dart';
import '../../reports/presentation/dashboard_card.dart';
import '../../reports/presentation/dashboard_panel.dart';
import '../../reports/presentation/reports_controller.dart';
import '../../../core/l10n/locale_controller.dart';

/// Landing page after login. Phones: today's numbers, then the menu. Wide screens (the navigation rail is
/// the menu): the full dashboard for managers, shortcuts for everyone else.
class HomePage extends ConsumerWidget {
  const HomePage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).valueOrNull;
    final reportStoreId = ref.watch(reportStoreProvider);
    final unread = ref.watch(unreadCountProvider).valueOrNull ?? 0;
    final canSeeDashboard =
        (user?.can('reports.view') ?? false) && reportStoreId != null;

    return Scaffold(
      appBar: AppBar(
        title: const Text('ShopFlow'),
        actions: [
          IconButton(
            key: const Key('home-notifications'),
            tooltip: 'Notifications',
            icon: Badge(
              isLabelVisible: unread > 0,
              label: Text('$unread'),
              child: const Icon(Icons.notifications_none),
            ),
            onPressed: () => context.push(notificationsPath),
          ),
          IconButton(
            tooltip: 'Sign out',
            icon: const Icon(Icons.logout),
            onPressed: () => ref.read(authControllerProvider.notifier).logout(),
          ),
        ],
      ),
      body: user == null
          ? const SizedBox.shrink()
          : isWideLayout(context)
          ? _WideHome(
              user: user,
              storeId: canSeeDashboard ? reportStoreId : null,
            )
          : _PhoneHome(
              user: user,
              storeId: canSeeDashboard ? reportStoreId : null,
            ),
    );
  }
}

/// The menu of the phone layout: every section the user may open, plus the catalog lists that live under Products.
class _PhoneHome extends StatelessWidget {
  const _PhoneHome({required this.user, required this.storeId});
  final User user;
  final int? storeId;

  static const _catalog = [
    (Icons.category_outlined, 'Categories', '/categories'),
    (Icons.sell_outlined, 'Brands', '/brands'),
    (Icons.straighten, 'Units', '/units'),
  ];

  @override
  Widget build(BuildContext context) {
    final destinations = destinationsFor(user).where(
      (d) =>
          d.path != '/' && d.path != notificationsPath && d.path != '/exports',
    );
    return ListView(
      children: [
        ListTile(title: Text('Hello, ${user.name}')),
        if (storeId != null) DashboardCard(storeId: storeId!),
        for (final d in destinations) ...[
          ListTile(
            leading: Icon(d.icon),
            title: Text(d.label(context.l10n)),
            onTap: () => context.push(d.path),
          ),
          if (d.path == '/products')
            for (final (icon, label, path) in _catalog)
              ListTile(
                leading: Icon(icon),
                title: Text(label),
                onTap: () => context.push(path),
              ),
        ],
      ],
    );
  }
}

class _WideHome extends ConsumerWidget {
  const _WideHome({required this.user, required this.storeId});
  final User user;
  final int? storeId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final shortcuts = destinationsFor(
      user,
    ).where((d) => d.path != '/' && d.path != notificationsPath);
    return ListView(
      padding: const EdgeInsets.all(24),
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                'Hello, ${user.name}',
                style: Theme.of(context).textTheme.headlineSmall,
              ),
            ),
            if (storeId != null && user.stores.length > 1)
              DropdownButton<int>(
                key: const Key('home-store'),
                value: storeId,
                items: [
                  for (final st in user.stores)
                    DropdownMenuItem(value: st.id, child: Text(st.name)),
                ],
                onChanged: (id) {
                  if (id != null) {
                    ref.read(reportStoreProvider.notifier).state = id;
                  }
                },
              ),
          ],
        ),
        const SizedBox(height: 16),
        if (storeId != null)
          DashboardPanel(storeId: storeId!)
        else
          Wrap(
            spacing: 12,
            runSpacing: 12,
            children: [
              for (final d in shortcuts)
                SizedBox(
                  width: 220,
                  child: Card(
                    child: InkWell(
                      key: ValueKey('shortcut-${d.path}'),
                      onTap: () => context.go(d.path),
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Row(
                          children: [
                            Icon(d.icon),
                            const SizedBox(width: 12),
                            Expanded(child: Text(d.label(context.l10n))),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
            ],
          ),
      ],
    );
  }
}
