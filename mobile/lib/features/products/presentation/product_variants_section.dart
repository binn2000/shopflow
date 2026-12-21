import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../domain/product_variant.dart';
import 'products_controller.dart';
import 'variant_form_dialog.dart';
import '../../../core/l10n/locale_controller.dart';

/// Variants list on the product edit page (loads the product detail).
class ProductVariantsSection extends ConsumerWidget {
  const ProductVariantsSection({
    super.key,
    required this.productId,
    required this.canEdit,
  });

  final int productId;
  final bool canEdit;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final detail = ref.watch(productProvider(productId));
    final controller = ref.read(productVariantsControllerProvider(productId));

    Future<void> openForm([ProductVariant? v]) => showDialog<bool>(
      context: context,
      builder: (_) => VariantFormDialog(
        variant: v,
        onSubmit: v == null
            ? controller.create
            : (input) => controller.update(v.id, input),
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Divider(height: 32),
        Row(
          children: [
            Expanded(
              child: Text(
                context.l10n.prodVariants,
                style: Theme.of(context).textTheme.titleMedium,
              ),
            ),
            if (canEdit)
              TextButton.icon(
                onPressed: openForm,
                icon: const Icon(Icons.add),
                label: Text(context.l10n.prodAddVariant),
              ),
          ],
        ),
        detail.when(
          loading: () => const Padding(
            padding: EdgeInsets.all(16),
            child: Center(child: CircularProgressIndicator()),
          ),
          error: (e, _) => Text(
            e is ApiException ? e.message : context.l10n.prodCannotLoadVariants,
            style: TextStyle(color: Theme.of(context).colorScheme.error),
          ),
          data: (product) => Column(
            children: [
              for (final v in product.variants)
                ListTile(
                  key: ValueKey('variant-${v.id}'),
                  contentPadding: EdgeInsets.zero,
                  title: Text(v.name),
                  subtitle: Text(
                    [
                      v.sku,
                      if (v.barcode != null) v.barcode!,
                      if (v.isDefault) context.l10n.prodDefault,
                      if (!v.isActive) context.l10n.stockInactive,
                    ].join(' · '),
                  ),
                  trailing: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(formatVnd(v.price)),
                      if (canEdit && !v.isDefault)
                        IconButton(
                          tooltip: context.l10n.prodDeleteVariantTip,
                          icon: const Icon(Icons.delete_outline),
                          onPressed: () =>
                              _confirmDelete(context, v, controller),
                        ),
                    ],
                  ),
                  onTap: canEdit ? () => openForm(v) : null,
                ),
            ],
          ),
        ),
      ],
    );
  }

  Future<void> _confirmDelete(
    BuildContext context,
    ProductVariant v,
    ProductVariantsController controller,
  ) async {
    final messenger = ScaffoldMessenger.of(context);
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(context.l10n.prodDeleteVariantQ),
        content: Text(context.l10n.prodDeleteVariantBody(v.name, v.sku)),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: Text(context.l10n.commonCancel),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: Text(context.l10n.commonDelete),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await controller.delete(v.id);
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
  }
}
