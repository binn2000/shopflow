import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../features/auth/presentation/auth_controller.dart';
import '../../features/auth/presentation/login_page.dart';
import '../../features/dashboard/presentation/home_page.dart';
import '../../features/inventory/domain/stock.dart';
import '../../features/inventory/presentation/stock_ledger_page.dart';
import '../../features/inventory/presentation/stock_page.dart';
import '../../features/products/domain/product.dart';
import '../../features/products/presentation/catalog_pages.dart';
import '../../features/products/presentation/product_form_page.dart';
import '../../features/products/presentation/products_page.dart';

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
      GoRoute(path: '/', builder: (_, _) => const HomePage()),
      GoRoute(path: '/categories', builder: (_, _) => const CategoriesPage()),
      GoRoute(path: '/brands', builder: (_, _) => const BrandsPage()),
      GoRoute(path: '/units', builder: (_, _) => const UnitsPage()),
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
              initial: state.extra is Product ? state.extra! as Product : null,
            ),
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
