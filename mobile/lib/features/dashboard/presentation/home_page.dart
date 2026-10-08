import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../auth/presentation/auth_controller.dart';
import '../../notifications/presentation/notifications_controller.dart';
import '../../reports/presentation/dashboard_card.dart';
import '../../reports/presentation/reports_controller.dart';

/// Landing page after login: today's numbers for managers, then the menu.
class HomePage extends ConsumerWidget {
  const HomePage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).valueOrNull;
    final reportStoreId = ref.watch(reportStoreProvider);
    final unread = ref.watch(unreadCountProvider).valueOrNull ?? 0;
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
            onPressed: () => context.push('/notifications'),
          ),
          IconButton(
            tooltip: 'Sign out',
            icon: const Icon(Icons.logout),
            onPressed: () => ref.read(authControllerProvider.notifier).logout(),
          ),
        ],
      ),
      body: ListView(
        children: [
          ListTile(title: Text('Hello, ${user?.name ?? ''}')),
          if ((user?.can('reports.view') ?? false) && reportStoreId != null)
            DashboardCard(storeId: reportStoreId),
          if (user?.can('reports.view') ?? false)
            ListTile(
              leading: const Icon(Icons.bar_chart_outlined),
              title: const Text('Reports'),
              onTap: () => context.push('/reports'),
            ),
          if (user?.can('orders.create') ?? false)
            ListTile(
              leading: const Icon(Icons.point_of_sale),
              title: const Text('Point of sale'),
              onTap: () => context.push('/pos'),
            ),
          if (user?.can('orders.view') ?? false)
            ListTile(
              leading: const Icon(Icons.receipt_long_outlined),
              title: const Text('Orders'),
              onTap: () => context.push('/orders'),
            ),
          if (user?.can('customers.view') ?? false)
            ListTile(
              leading: const Icon(Icons.people_outline),
              title: const Text('Customers'),
              onTap: () => context.push('/customers'),
            ),
          if (user?.can('products.view') ?? false) ...[
            for (final (icon, label, path) in const [
              (Icons.inventory_2_outlined, 'Products', '/products'),
              (Icons.category_outlined, 'Categories', '/categories'),
              (Icons.sell_outlined, 'Brands', '/brands'),
              (Icons.straighten, 'Units', '/units'),
            ])
              ListTile(
                leading: Icon(icon),
                title: Text(label),
                onTap: () => context.push(path),
              ),
          ],
          if (user?.can('purchases.view') ?? false)
            ListTile(
              leading: const Icon(Icons.local_shipping_outlined),
              title: const Text('Purchase orders'),
              onTap: () => context.push('/purchase-orders'),
            ),
          if (user?.can('suppliers.view') ?? false)
            ListTile(
              leading: const Icon(Icons.business_outlined),
              title: const Text('Suppliers'),
              onTap: () => context.push('/suppliers'),
            ),
          if (user?.can('inventory.view') ?? false)
            ListTile(
              leading: const Icon(Icons.warehouse_outlined),
              title: const Text('Stock'),
              onTap: () => context.push('/inventory'),
            ),
          if (user?.can('inventory.view') ?? false)
            ListTile(
              leading: const Icon(Icons.local_shipping_outlined),
              title: const Text('Transfers'),
              onTap: () => context.push('/transfers'),
            ),
        ],
      ),
    );
  }
}
