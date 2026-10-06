import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../auth/presentation/auth_controller.dart';

/// Placeholder landing page after login; replaced by the real dashboard in TASK-021.
class HomePage extends ConsumerWidget {
  const HomePage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).valueOrNull;
    return Scaffold(
      appBar: AppBar(
        title: const Text('ShopFlow'),
        actions: [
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
          if (user?.can('products.view') ?? false)
            ListTile(
              leading: const Icon(Icons.category_outlined),
              title: const Text('Categories'),
              onTap: () => context.push('/categories'),
            ),
          if (user?.can('products.view') ?? false)
            ListTile(
              leading: const Icon(Icons.sell_outlined),
              title: const Text('Brands'),
              onTap: () => context.push('/brands'),
            ),
        ],
      ),
    );
  }
}
