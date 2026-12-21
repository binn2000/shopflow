import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/state_message.dart';
import '../../../l10n/app_localizations.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/catalog.dart';
import 'catalog_controller.dart';
import 'catalog_form_dialog.dart';
import '../../../core/l10n/locale_controller.dart';

/// The three simple catalog resources and their wording in the active language.
enum CatalogKind {
  category,
  brand,
  unit;

  String title(AppLocalizations l) => switch (this) {
    category => l.catTitleCategories,
    brand => l.catTitleBrands,
    unit => l.catTitleUnits,
  };
  String newTitle(AppLocalizations l) => switch (this) {
    category => l.catNewCategory,
    brand => l.catNewBrand,
    unit => l.catNewUnit,
  };
  String editTitle(AppLocalizations l) => switch (this) {
    category => l.catEditCategory,
    brand => l.catEditBrand,
    unit => l.catEditUnit,
  };
  String search(AppLocalizations l) => switch (this) {
    category => l.catSearchCategories,
    brand => l.catSearchBrands,
    unit => l.catSearchUnits,
  };
  String empty(AppLocalizations l) => switch (this) {
    category => l.catEmptyCategories,
    brand => l.catEmptyBrands,
    unit => l.catEmptyUnits,
  };
  String deleteTitle(AppLocalizations l) => switch (this) {
    category => l.catDeleteCategory,
    brand => l.catDeleteBrand,
    unit => l.catDeleteUnit,
  };
}

/// List + search + create/edit/delete screen shared by simple catalog resources.
class CatalogListPage<T extends CatalogItem> extends ConsumerWidget {
  const CatalogListPage({
    super.key,
    required this.kind,
    required this.emptyIcon,
    required this.provider,
  });

  final CatalogKind kind;
  final IconData emptyIcon;
  final AsyncNotifierProvider<CatalogController<T>, List<T>> provider;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final state = ref.watch(provider);
    final controller = ref.read(provider.notifier);
    final user = ref.watch(authControllerProvider).valueOrNull;
    // UI hints only — the API enforces these permissions.
    final canCreate = user?.can('products.create') ?? false;
    final canUpdate = user?.can('products.update') ?? false;
    final canDelete = user?.can('products.delete') ?? false;

    Future<void> openForm([T? item]) => showDialog<bool>(
      context: context,
      builder: (_) => CatalogFormDialog(
        kind: kind,
        item: item,
        onSubmit: item == null
            ? controller.create
            : (input) => controller.save(item.id, input),
      ),
    );

    return Scaffold(
      appBar: AppBar(title: Text(kind.title(context.l10n))),
      floatingActionButton: canCreate
          ? FloatingActionButton(
              tooltip: kind.newTitle(context.l10n),
              onPressed: openForm,
              child: const Icon(Icons.add),
            )
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
            child: TextField(
              key: const Key('catalog-search'),
              decoration: InputDecoration(
                prefixIcon: const Icon(Icons.search),
                hintText: kind.search(context.l10n),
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
                error: (e, _) => StateMessage(
                  icon: Icons.error_outline,
                  text: e is ApiException
                      ? e.message
                      : context.l10n.commonSomethingWentWrong,
                  actionLabel: context.l10n.commonRetry,
                  onAction: controller.refresh,
                ),
                data: (items) => items.isEmpty
                    ? StateMessage(
                        icon: emptyIcon,
                        text: kind.empty(context.l10n),
                      )
                    : ListView.separated(
                        physics: const AlwaysScrollableScrollPhysics(),
                        itemCount: items.length,
                        separatorBuilder: (_, _) => const Divider(height: 1),
                        itemBuilder: (context, i) => _CatalogTile(
                          item: items[i],
                          onEdit: canUpdate ? () => openForm(items[i]) : null,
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
    T item,
    CatalogController<T> controller,
  ) async {
    final messenger = ScaffoldMessenger.of(context);
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(kind.deleteTitle(ctx.l10n)),
        content: Text(ctx.l10n.catWillBeRemoved(item.name)),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: Text(ctx.l10n.commonCancel),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: Text(ctx.l10n.commonDelete),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await controller.delete(item.id);
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
  }
}

class _CatalogTile extends StatelessWidget {
  const _CatalogTile({required this.item, this.onEdit, this.onDelete});

  final CatalogItem item;
  final VoidCallback? onEdit;
  final VoidCallback? onDelete;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      title: Text(item.name),
      subtitle: item.description == null ? null : Text(item.description!),
      leading: Icon(
        item.isActive ? Icons.check_circle : Icons.pause_circle,
        color: item.isActive ? Colors.green : Colors.grey,
      ),
      onTap: onEdit,
      trailing: onDelete == null
          ? null
          : IconButton(
              tooltip: context.l10n.commonDeleteTooltip,
              icon: const Icon(Icons.delete_outline),
              onPressed: onDelete,
            ),
    );
  }
}
