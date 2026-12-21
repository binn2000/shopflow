import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/product.dart';
import 'categories_controller.dart';
import 'products_controller.dart';
import '../../../core/l10n/locale_controller.dart';

class ProductsPage extends ConsumerStatefulWidget {
  const ProductsPage({super.key});

  @override
  ConsumerState<ProductsPage> createState() => _ProductsPageState();
}

class _ProductsPageState extends ConsumerState<ProductsPage> {
  final _search = TextEditingController();
  int? _categoryId;

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  void _applyFilter() => ref
      .read(productsControllerProvider.notifier)
      .setFilter(query: _search.text, categoryId: _categoryId);

  @override
  Widget build(BuildContext context) {
    final state = ref.watch(productsControllerProvider);
    final controller = ref.read(productsControllerProvider.notifier);
    final categories = ref.watch(categoriesControllerProvider).valueOrNull;
    final canCreate =
        ref.watch(authControllerProvider).valueOrNull?.can('products.create') ??
        false;

    return Scaffold(
      appBar: AppBar(title: Text(context.l10n.navProducts)),
      floatingActionButton: canCreate
          ? FloatingActionButton(
              tooltip: context.l10n.prodNewTooltip,
              onPressed: () => context.push('/products/new'),
              child: const Icon(Icons.add),
            )
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
            child: TextField(
              key: const Key('product-search'),
              controller: _search,
              decoration: InputDecoration(
                prefixIcon: const Icon(Icons.search),
                hintText: context.l10n.prodSearchHint,
              ),
              textInputAction: TextInputAction.search,
              onSubmitted: (_) => _applyFilter(),
            ),
          ),
          if (categories != null && categories.isNotEmpty)
            SizedBox(
              height: 52,
              child: ListView(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.symmetric(horizontal: 12),
                children: [
                  for (final c in [null, ...categories])
                    Padding(
                      padding: const EdgeInsets.all(4),
                      child: ChoiceChip(
                        label: Text(c?.name ?? context.l10n.commonAll),
                        selected: _categoryId == c?.id,
                        onSelected: (_) {
                          setState(() => _categoryId = c?.id);
                          _applyFilter();
                        },
                      ),
                    ),
                ],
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
                data: (list) => list.items.isEmpty
                    ? StateMessage(
                        icon: Icons.inventory_2_outlined,
                        text: context.l10n.prodEmpty,
                      )
                    : NotificationListener<ScrollNotification>(
                        onNotification: (n) {
                          if (n.metrics.extentAfter < 300) {
                            controller.loadMore();
                          }
                          return false;
                        },
                        child: ListView.separated(
                          physics: const AlwaysScrollableScrollPhysics(),
                          itemCount: list.items.length + (list.hasMore ? 1 : 0),
                          separatorBuilder: (_, _) => const Divider(height: 1),
                          itemBuilder: (context, i) => i == list.items.length
                              ? const Padding(
                                  padding: EdgeInsets.all(16),
                                  child: Center(
                                    child: CircularProgressIndicator(),
                                  ),
                                )
                              : _ProductTile(product: list.items[i]),
                        ),
                      ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _ProductTile extends StatelessWidget {
  const _ProductTile({required this.product});
  final Product product;

  @override
  Widget build(BuildContext context) {
    final subtitle = [
      product.sku,
      if (product.category != null) product.category!.name,
      if (product.variantsCount > 1)
        context.l10n.prodVariantsCount(product.variantsCount),
      if (!product.isActive) context.l10n.stockInactive,
    ].join(' · ');
    return ListTile(
      title: Text(product.name),
      subtitle: Text(subtitle),
      trailing: Text(
        formatVnd(product.price),
        style: Theme.of(context).textTheme.titleMedium,
      ),
      onTap: () => context.push('/products/${product.id}', extra: product),
    );
  }
}
