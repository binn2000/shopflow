import '../../features/offline/presentation/offline_sales_page.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../features/audit/presentation/audit_page.dart';
import '../../features/auth/presentation/auth_controller.dart';
import '../../features/auth/presentation/login_page.dart';
import '../../features/cash/presentation/cash_page.dart';
import '../../features/customers/presentation/customer_history_page.dart';
import '../../features/customers/presentation/customers_page.dart';
import '../../features/dashboard/presentation/home_page.dart';
import '../../features/online_orders/presentation/online_orders_page.dart';
import '../../features/online_orders/presentation/stock_conflicts_page.dart';
import '../../features/orders/presentation/order_detail_page.dart';
import '../../features/orders/presentation/orders_page.dart';
import '../../features/orders/presentation/review_queue_page.dart';
import '../../features/pos/presentation/pos_page.dart';
import '../../features/reports/presentation/reports_page.dart';
import '../../features/purchases/presentation/new_purchase_order_page.dart';
import '../../features/profile/presentation/profile_page.dart';
import '../../features/purchases/presentation/payables_pages.dart';
import '../../features/staff/presentation/staff_page.dart';
import '../../features/purchases/presentation/purchase_order_detail_page.dart';
import '../../features/purchases/presentation/purchase_orders_page.dart';
import '../../features/purchases/presentation/suppliers_page.dart';
import '../../features/exports/presentation/exports_page.dart';
import '../../features/inventory/domain/stock.dart';
import '../../features/notifications/presentation/notifications_page.dart';
import '../../features/inventory/presentation/stock_ledger_page.dart';
import '../../features/inventory/presentation/send_transfer_page.dart';
import '../../features/inventory/presentation/stock_page.dart';
import '../../features/inventory/presentation/transfer_detail_page.dart';
import '../../features/inventory/presentation/transfers_page.dart';
import '../../features/products/domain/product.dart';
import '../../features/products/presentation/catalog_pages.dart';
import '../../features/products/presentation/product_form_page.dart';
import '../../features/products/presentation/products_page.dart';
import '../../shared/layout/app_shell.dart';

final appRouterProvider = Provider<GoRouter>((ref) {
  // Re-run redirects whenever the session changes.
  final refresh = ValueNotifier<int>(0);
  ref.listen(authControllerProvider, (_, _) => refresh.value++);
  ref.onDispose(refresh.dispose);

  return GoRouter(
    initialLocation: '/',
    refreshListenable: refresh,
    redirect: (context, state) {
      final auth = ref.read(authControllerProvider);
      final loc = state.matchedLocation;
      if (auth.isLoading) return loc == '/splash' ? null : '/splash';
      final signedIn = auth.valueOrNull != null;
      if (!signedIn) return loc == '/login' ? null : '/login';
      return (loc == '/login' || loc == '/splash') ? '/' : null;
    },
    routes: [
      // Every staff screen lives in the shell: a navigation rail on wide screens, nothing extra on phones.
      ShellRoute(
        builder: (context, state, child) =>
            AppShell(location: state.uri.path, child: child),
        routes: [
          GoRoute(path: '/', builder: (_, _) => const HomePage()),
          GoRoute(
            path: '/categories',
            builder: (_, _) => const CategoriesPage(),
          ),
          GoRoute(path: '/brands', builder: (_, _) => const BrandsPage()),
          GoRoute(path: '/units', builder: (_, _) => const UnitsPage()),
          GoRoute(
            path: '/customers',
            builder: (_, _) => const CustomersPage(),
            routes: [
              GoRoute(
                path: ':id/history',
                builder: (_, s) => CustomerHistoryPage(
                  customerId: int.parse(s.pathParameters['id']!),
                  customerName: s.extra as String?,
                ),
              ),
            ],
          ),
          GoRoute(path: '/pos', builder: (_, _) => const PosPage()),
          GoRoute(
            path: '/cash',
            builder: (_, _) => const CashPage(),
            routes: [
              GoRoute(
                path: ':storeId/:id',
                builder: (_, s) => ShiftDetailPage(
                  storeId: int.parse(s.pathParameters['storeId']!),
                  shiftId: int.parse(s.pathParameters['id']!),
                ),
              ),
            ],
          ),
          GoRoute(path: '/staff', builder: (_, _) => const StaffPage()),
          GoRoute(path: '/profile', builder: (_, _) => const ProfilePage()),
          GoRoute(path: '/reports', builder: (_, _) => const ReportsPage()),
          GoRoute(
            path: '/notifications',
            builder: (_, _) => const NotificationsPage(),
          ),
          GoRoute(path: '/exports', builder: (_, _) => const ExportsPage()),
          GoRoute(path: '/suppliers', builder: (_, _) => const SuppliersPage()),
          GoRoute(
            path: '/payables',
            builder: (_, _) => const PayablesPage(),
            routes: [
              GoRoute(
                path: ':supplierId',
                builder: (_, s) => SupplierAccountPage(
                  supplierId: int.parse(s.pathParameters['supplierId']!),
                ),
              ),
            ],
          ),
          GoRoute(
            path: '/purchase-orders',
            builder: (_, _) => const PurchaseOrdersPage(),
            routes: [
              GoRoute(
                path: ':storeId/new',
                builder: (_, s) => NewPurchaseOrderPage(
                  storeId: int.parse(s.pathParameters['storeId']!),
                ),
              ),
              GoRoute(
                path: ':storeId/:id/edit',
                builder: (_, s) => EditPurchaseOrderPage(
                  storeId: int.parse(s.pathParameters['storeId']!),
                  orderId: int.parse(s.pathParameters['id']!),
                ),
              ),
              GoRoute(
                path: ':storeId/:id',
                builder: (_, s) => PurchaseOrderDetailPage(
                  storeId: int.parse(s.pathParameters['storeId']!),
                  orderId: int.parse(s.pathParameters['id']!),
                ),
              ),
            ],
          ),
          GoRoute(path: '/audit-log', builder: (_, _) => const AuditPage()),
          GoRoute(
            path: '/offline-sales',
            builder: (_, _) => const OfflineSalesPage(),
          ),
          GoRoute(
            path: '/online-orders',
            builder: (_, _) => const OnlineOrdersPage(),
          ),
          GoRoute(
            path: '/stock-conflicts',
            builder: (_, _) => const StockConflictsPage(),
          ),
          GoRoute(path: '/reviews', builder: (_, _) => const ReviewQueuePage()),
          GoRoute(
            path: '/orders',
            builder: (_, _) => const OrdersPage(),
            routes: [
              GoRoute(
                path: ':storeId/:id',
                builder: (_, s) => OrderDetailPage(
                  storeId: int.parse(s.pathParameters['storeId']!),
                  orderId: int.parse(s.pathParameters['id']!),
                ),
              ),
            ],
          ),
          GoRoute(
            path: '/transfers',
            builder: (_, _) => const TransfersPage(),
            routes: [
              GoRoute(
                path: ':storeId/new',
                builder: (_, s) => SendTransferPage(
                  storeId: int.parse(s.pathParameters['storeId']!),
                ),
              ),
              GoRoute(
                path: ':storeId/:id',
                builder: (_, s) => TransferDetailPage(
                  storeId: int.parse(s.pathParameters['storeId']!),
                  transferId: int.parse(s.pathParameters['id']!),
                ),
              ),
            ],
          ),
          GoRoute(
            path: '/inventory',
            builder: (_, _) => const StockPage(),
            routes: [
              GoRoute(
                path: ':storeId/ledger/:variantId',
                builder: (_, state) => StockLedgerPage(
                  storeId: int.parse(state.pathParameters['storeId']!),
                  variantId: int.parse(state.pathParameters['variantId']!),
                  level: state.extra is StockLevel
                      ? state.extra! as StockLevel
                      : null,
                ),
              ),
            ],
          ),
          GoRoute(
            path: '/products',
            builder: (_, _) => const ProductsPage(),
            routes: [
              GoRoute(path: 'new', builder: (_, _) => const ProductFormPage()),
              GoRoute(
                path: ':id',
                builder: (_, state) => ProductFormPage(
                  productId: int.parse(state.pathParameters['id']!),
                  initial: state.extra is Product
                      ? state.extra! as Product
                      : null,
                ),
              ),
            ],
          ),
        ],
      ),
      GoRoute(path: '/login', builder: (_, _) => const LoginPage()),
      GoRoute(
        path: '/splash',
        builder: (_, _) =>
            const Scaffold(body: Center(child: CircularProgressIndicator())),
      ),
    ],
  );
});
