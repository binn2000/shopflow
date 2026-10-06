import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/category.dart';
import 'categories_controller.dart';
import 'category_form_dialog.dart';

class CategoriesPage extends ConsumerWidget {
  const CategoriesPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final state = ref.watch(categoriesControllerProvider);
    final user = ref.watch(authControllerProvider).valueOrNull;
    final controller = ref.read(categoriesControllerProvider.notifier);
    // UI hints only — the API enforces these permissions.
    final canCreate = user?.can('products.create') ?? false;
    final canUpdate = user?.can('products.update') ?? false;
    final canDelete = user?.can('products.delete') ?? false;

    return Scaffold(
      appBar: AppBar(title: const Text('Categories')),
      floatingActionButton: canCreate
          ? FloatingActionButton(
              tooltip: 'New category',
              onPressed: () => showDialog<bool>(
                context: context,
                builder: (_) => CategoryFormDialog(onSubmit: controller.create),
              ),
              child: const Icon(Icons.add),
            )
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
            child: TextField(
              key: const Key('category-search'),
              decoration: const InputDecoration(
                prefixIcon: Icon(Icons.search),
                hintText: 'Search categories',
              ),
              textInputAction: TextInputAction.search,
              onSubmitted: controller.search,
            ),
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: controller.refresh,
              child: state.when(
                skipLoadingOnRefresh: true,
                loading: () => const Center(child: CircularProgressIndicator()),
                error: (e, _) => _Message(
                  icon: Icons.error_outline,
                  text: e is ApiException ? e.message : 'Something went wrong',
                  actionLabel: 'Retry',
                  onAction: controller.refresh,
                ),
                data: (items) => items.isEmpty
                    ? const _Message(
                        icon: Icons.category_outlined,
                        text: 'No categories yet',
                      )
                    : ListView.separated(
                        physics: const AlwaysScrollableScrollPhysics(),
                        itemCount: items.length,
                        separatorBuilder: (_, _) => const Divider(height: 1),
                        itemBuilder: (context, i) => _CategoryTile(
                          category: items[i],
                          onEdit: canUpdate
                              ? () => showDialog<bool>(
                                  context: context,
                                  builder: (_) => CategoryFormDialog(
                                    category: items[i],
                                    onSubmit: (input) =>
                                        controller.save(items[i].id, input),
                                  ),
                                )
                              : null,
                          onDelete: canDelete
                              ? () => _confirmDelete(
                                  context,
                                  items[i],
                                  controller,
                                )
                              : null,
                        ),
                      ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _confirmDelete(
    BuildContext context,
    Category category,
    CategoriesController controller,
  ) async {
    final messenger = ScaffoldMessenger.of(context);
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Delete category?'),
        content: Text('"${category.name}" will be removed.'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Delete'),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await controller.delete(category.id);
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
  }
}

class _CategoryTile extends StatelessWidget {
  const _CategoryTile({required this.category, this.onEdit, this.onDelete});

  final Category category;
  final VoidCallback? onEdit;
  final VoidCallback? onDelete;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      title: Text(category.name),
      subtitle: category.description == null
          ? null
          : Text(category.description!),
      leading: Icon(
        category.isActive ? Icons.check_circle : Icons.pause_circle,
        color: category.isActive ? Colors.green : Colors.grey,
      ),
      onTap: onEdit,
      trailing: onDelete == null
          ? null
          : IconButton(
              tooltip: 'Delete',
              icon: const Icon(Icons.delete_outline),
              onPressed: onDelete,
            ),
    );
  }
}

class _Message extends StatelessWidget {
  const _Message({
    required this.icon,
    required this.text,
    this.actionLabel,
    this.onAction,
  });

  final IconData icon;
  final String text;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    // ListView so pull-to-refresh also works on empty/error states.
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      children: [
        const SizedBox(height: 120),
        Icon(icon, size: 48),
        const SizedBox(height: 12),
        Center(child: Text(text)),
        if (onAction != null)
          Center(
            child: TextButton(onPressed: onAction, child: Text(actionLabel!)),
          ),
      ],
    );
  }
}
