import 'package:flutter/material.dart';

import '../../features/auth/domain/user.dart';
import '../../l10n/app_localizations.dart';

/// Keys of the navigation labels; resolved against the active language at build time.
enum NavLabel {
  home,
  pos,
  orders,
  onlineOrders,
  stockConflicts,
  reviews,
  cash,
  customers,
  products,
  stock,
  transfers,
  purchaseOrders,
  suppliers,
  reports,
  exports,
  staff,
  auditLog,
  notifications,
  myAccount;

  String of(AppLocalizations l) => switch (this) {
    home => l.navHome,
    pos => l.navPos,
    orders => l.navOrders,
    onlineOrders => l.navOnlineOrders,
    stockConflicts => l.navStockConflicts,
    reviews => l.navReviews,
    cash => l.navCash,
    customers => l.navCustomers,
    products => l.navProducts,
    stock => l.navStock,
    transfers => l.navTransfers,
    purchaseOrders => l.navPurchaseOrders,
    suppliers => l.navSuppliers,
    reports => l.navReports,
    exports => l.navExports,
    staff => l.navStaff,
    auditLog => l.navAuditLog,
    notifications => l.navNotifications,
    myAccount => l.navMyAccount,
  };
}

/// One entry of the staff navigation (rail on wide screens, home menu on phones).
/// [permission] only decides whether the entry is shown — the backend enforces access.
class NavDestination {
  const NavDestination({
    required this.labelKey,
    required this.icon,
    required this.path,
    this.permission,
  });

  final NavLabel labelKey;

  String label(AppLocalizations l) => labelKey.of(l);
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
  NavDestination(labelKey: NavLabel.home, icon: Icons.home_outlined, path: '/'),
  NavDestination(
    labelKey: NavLabel.pos,
    icon: Icons.point_of_sale,
    path: '/pos',
    permission: 'orders.create',
  ),
  NavDestination(
    labelKey: NavLabel.orders,
    icon: Icons.receipt_long_outlined,
    path: '/orders',
    permission: 'orders.view',
  ),
  NavDestination(
    labelKey: NavLabel.onlineOrders,
    icon: Icons.shopping_bag_outlined,
    path: '/online-orders',
    permission: 'orders.view',
  ),
  NavDestination(
    labelKey: NavLabel.stockConflicts,
    icon: Icons.rule,
    path: '/stock-conflicts',
    permission: 'orders.review',
  ),
  NavDestination(
    labelKey: NavLabel.reviews,
    icon: Icons.flag_outlined,
    path: '/reviews',
    permission: 'orders.review',
  ),
  NavDestination(
    labelKey: NavLabel.cash,
    icon: Icons.payments_outlined,
    path: '/cash',
    permission: 'cash.manage',
  ),
  NavDestination(
    labelKey: NavLabel.customers,
    icon: Icons.people_outline,
    path: '/customers',
    permission: 'customers.view',
  ),
  NavDestination(
    labelKey: NavLabel.products,
    icon: Icons.category_outlined,
    path: '/products',
    permission: 'products.view',
  ),
  NavDestination(
    labelKey: NavLabel.stock,
    icon: Icons.inventory_2_outlined,
    path: '/inventory',
    permission: 'inventory.view',
  ),
  NavDestination(
    labelKey: NavLabel.transfers,
    icon: Icons.local_shipping_outlined,
    path: '/transfers',
    permission: 'inventory.view',
  ),
  NavDestination(
    labelKey: NavLabel.purchaseOrders,
    icon: Icons.assignment_outlined,
    path: '/purchase-orders',
    permission: 'purchases.view',
  ),
  NavDestination(
    labelKey: NavLabel.suppliers,
    icon: Icons.business_outlined,
    path: '/suppliers',
    permission: 'suppliers.view',
  ),
  NavDestination(
    labelKey: NavLabel.reports,
    icon: Icons.bar_chart_outlined,
    path: '/reports',
    permission: 'reports.view',
  ),
  NavDestination(
    labelKey: NavLabel.exports,
    icon: Icons.file_download_outlined,
    path: '/exports',
    permission: 'reports.view',
  ),
  NavDestination(
    labelKey: NavLabel.staff,
    icon: Icons.badge_outlined,
    path: '/staff',
    permission: 'users.view',
  ),
  NavDestination(
    labelKey: NavLabel.auditLog,
    icon: Icons.shield_outlined,
    path: '/audit-log',
    permission: 'audit.view',
  ),
  NavDestination(
    labelKey: NavLabel.notifications,
    icon: Icons.notifications_none,
    path: notificationsPath,
  ),
  NavDestination(
    labelKey: NavLabel.myAccount,
    icon: Icons.account_circle_outlined,
    path: '/profile',
  ),
];

List<NavDestination> destinationsFor(User user) => [
  for (final d in staffDestinations)
    if (d.visibleTo(user)) d,
];
