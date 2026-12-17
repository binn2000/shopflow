import 'package:flutter/material.dart';

import '../../features/auth/domain/user.dart';

/// One entry of the staff navigation (rail on wide screens, home menu on phones).
/// [permission] only decides whether the entry is shown — the backend enforces access.
class NavDestination {
  const NavDestination({
    required this.label,
    required this.icon,
    required this.path,
    this.permission,
  });

  final String label;
  final IconData icon;
  final String path;
  final String? permission;

  bool visibleTo(User user) => permission == null || user.can(permission!);

  /// `/orders/1/7` belongs to `/orders`; `/` only matches itself.
  bool matches(String location) => path == '/'
      ? location == '/'
      : location == path || location.startsWith('$path/');
}

const notificationsPath = '/notifications';

const staffDestinations = <NavDestination>[
  NavDestination(label: 'Home', icon: Icons.home_outlined, path: '/'),
  NavDestination(
    label: 'Point of sale',
    icon: Icons.point_of_sale,
    path: '/pos',
    permission: 'orders.create',
  ),
  NavDestination(
    label: 'Orders',
    icon: Icons.receipt_long_outlined,
    path: '/orders',
    permission: 'orders.view',
  ),
  NavDestination(
    label: 'Cash drawer',
    icon: Icons.payments_outlined,
    path: '/cash',
    permission: 'cash.manage',
  ),
  NavDestination(
    label: 'Customers',
    icon: Icons.people_outline,
    path: '/customers',
    permission: 'customers.view',
  ),
  NavDestination(
    label: 'Products',
    icon: Icons.category_outlined,
    path: '/products',
    permission: 'products.view',
  ),
  NavDestination(
    label: 'Stock',
    icon: Icons.inventory_2_outlined,
    path: '/inventory',
    permission: 'inventory.view',
  ),
  NavDestination(
    label: 'Transfers',
    icon: Icons.local_shipping_outlined,
    path: '/transfers',
    permission: 'inventory.view',
  ),
  NavDestination(
    label: 'Purchase orders',
    icon: Icons.assignment_outlined,
    path: '/purchase-orders',
    permission: 'purchases.view',
  ),
  NavDestination(
    label: 'Suppliers',
    icon: Icons.business_outlined,
    path: '/suppliers',
    permission: 'suppliers.view',
  ),
  NavDestination(
    label: 'Reports',
    icon: Icons.bar_chart_outlined,
    path: '/reports',
    permission: 'reports.view',
  ),
  NavDestination(
    label: 'Exports',
    icon: Icons.file_download_outlined,
    path: '/exports',
    permission: 'reports.view',
  ),
  NavDestination(
    label: 'Staff',
    icon: Icons.badge_outlined,
    path: '/staff',
    permission: 'users.view',
  ),
  NavDestination(
    label: 'Audit log',
    icon: Icons.shield_outlined,
    path: '/audit-log',
    permission: 'audit.view',
  ),
  NavDestination(
    label: 'Notifications',
    icon: Icons.notifications_none,
    path: notificationsPath,
  ),
  NavDestination(
    label: 'My account',
    icon: Icons.account_circle_outlined,
    path: '/profile',
  ),
];

List<NavDestination> destinationsFor(User user) => [
  for (final d in staffDestinations)
    if (d.visibleTo(user)) d,
];
