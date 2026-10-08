import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/catalog.dart';
import '../domain/product.dart';
import 'brands_controller.dart';
import 'categories_controller.dart';
import 'product_variants_section.dart';
import 'products_controller.dart';
import 'units_controller.dart';

/// Create (productId == null) or edit a product. [initial] avoids a reload
/// when opened from the list; deep links load by id.
class ProductFormPage extends ConsumerWidget {
  const ProductFormPage({super.key, this.productId, this.initial});

  final int? productId;
  final Product? initial;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (productId == null || initial != null) {
      return _ProductForm(product: initial);
    }
    return ref
        .watch(productProvider(productId!))
        .when(
          loading: () =>
              const Scaffold(body: Center(child: CircularProgressIndicator())),
          error: (e, _) => Scaffold(
            appBar: AppBar(),
            body: StateMessage(
              icon: Icons.error_outline,
              text: e is ApiException ? e.message : 'Something went wrong',
            ),
          ),
          data: (p) => _ProductForm(product: p),
        );
  }
}

class _ProductForm extends ConsumerStatefulWidget {
  const _ProductForm({this.product});
  final Product? product;

  @override
  ConsumerState<_ProductForm> createState() => _ProductFormState();
}

class _ProductFormState extends ConsumerState<_ProductForm> {
  final _formKey = GlobalKey<FormState>();
  late final Product? _p = widget.product;
  late final _name = TextEditingController(text: _p?.name);
  late final _sku = TextEditingController(text: _p?.sku);
  late final _barcode = TextEditingController(text: _p?.barcode);
  late final _price = TextEditingController(text: _p?.price.toString());
  late final _cost = TextEditingController(text: _p?.costPrice?.toString());
  late final _description = TextEditingController(text: _p?.description);
  late int? _categoryId = _p?.category?.id;
  late int? _brandId = _p?.brand?.id;
  late int? _unitId = _p?.unit?.id;
  late int _vatRate = _p?.vatRate ?? 10;
  late bool _trackInventory = _p?.trackInventory ?? true;
  late bool _active = _p?.isActive ?? true;
  bool _saving = false;
  String? _error;
  Map<String, dynamic> _fieldErrors = const {};

  bool get _isEdit => _p != null;

  @override
  void dispose() {
    for (final c in [_name, _sku, _barcode, _price, _cost, _description]) {
      c.dispose();
    }
    super.dispose();
  }

  String? _apiError(String field) {
    final v = _fieldErrors[field];
    return v is List && v.isNotEmpty ? v.first.toString() : null;
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    final input = ProductInput(
      name: _name.text,
      sku: _sku.text,
      barcode: _barcode.text,
      price: parseVnd(_price.text)!,
      costPrice: parseVnd(_cost.text),
      description: _description.text,
      categoryId: _categoryId,
      brandId: _brandId,
      unitId: _unitId,
      vatRate: _vatRate,
      trackInventory: _trackInventory,
      isActive: _active,
    );
    setState(() {
      _saving = true;
      _error = null;
      _fieldErrors = const {};
    });
    final controller = ref.read(productsControllerProvider.notifier);
    try {
      _isEdit
          ? await controller.save(_p!.id, input)
          : await controller.create(input);
      if (mounted) context.pop();
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _fieldErrors = e.errors;
        _error = e.isValidation
            ? 'Please fix the highlighted fields.'
            : e.message;
      });
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _delete() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Delete product?'),
        content: Text('"${_p!.name}" will be removed from the catalog.'),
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
    if (ok != true || !mounted) return;
    try {
      await ref.read(productsControllerProvider.notifier).delete(_p!.id);
      if (mounted) context.pop();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  Widget _lookup<T extends CatalogItem>({
    required String label,
    required String field,
    required List<T>? items,
    required int? value,
    required ValueChanged<int?> onChanged,
  }) {
    final options = items ?? const [];
    // Keep the current value selectable even if it is inactive / not loaded.
    final known = value == null || options.any((o) => o.id == value);
    return DropdownButtonFormField<int?>(
      initialValue: known ? value : null,
      decoration: InputDecoration(
        labelText: label,
        errorText: _apiError(field),
      ),
      items: [
        const DropdownMenuItem<int?>(value: null, child: Text('None')),
        for (final o in options)
          DropdownMenuItem<int?>(value: o.id, child: Text(o.name)),
      ],
      onChanged: onChanged,
    );
  }

  @override
  Widget build(BuildContext context) {
    final user = ref.watch(authControllerProvider).valueOrNull;
    final canSave =
        user?.can(_isEdit ? 'products.update' : 'products.create') ?? false;
    final canDelete = _isEdit && (user?.can('products.delete') ?? false);
    final digitsOnly = [FilteringTextInputFormatter.digitsOnly];

    return Scaffold(
      appBar: AppBar(
        title: Text(_isEdit ? 'Edit product' : 'New product'),
        actions: [
          if (canDelete)
            IconButton(
              tooltip: 'Delete',
              icon: const Icon(Icons.delete_outline),
              onPressed: _saving ? null : _delete,
            ),
        ],
      ),
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            TextFormField(
              key: const Key('product-name'),
              controller: _name,
              enabled: canSave,
              maxLength: 200,
              decoration: InputDecoration(
                labelText: 'Name',
                errorText: _apiError('name'),
              ),
              validator: (v) =>
                  (v == null || v.trim().isEmpty) ? 'Name is required' : null,
            ),
            TextFormField(
              key: const Key('product-sku'),
              controller: _sku,
              enabled: canSave,
              maxLength: 64,
              decoration: InputDecoration(
                labelText: 'SKU (default variant)',
                errorText: _apiError('sku'),
              ),
              validator: (v) =>
                  (v == null || v.trim().isEmpty) ? 'SKU is required' : null,
            ),
            TextFormField(
              key: const Key('product-barcode'),
              controller: _barcode,
              enabled: canSave,
              maxLength: 64,
              keyboardType: TextInputType.visiblePassword, // no autocorrect
              decoration: InputDecoration(
                labelText: 'Barcode (EAN/UPC or internal, optional)',
                errorText: _apiError('barcode'),
              ),
            ),
            TextFormField(
              key: const Key('product-price'),
              controller: _price,
              enabled: canSave,
              keyboardType: TextInputType.number,
              inputFormatters: digitsOnly,
              decoration: InputDecoration(
                labelText: 'Price (VND, default variant)',
                errorText: _apiError('price'),
              ),
              validator: (v) =>
                  parseVnd(v ?? '') == null ? 'Price is required' : null,
            ),
            TextFormField(
              key: const Key('product-cost'),
              controller: _cost,
              enabled: canSave,
              keyboardType: TextInputType.number,
              inputFormatters: digitsOnly,
              decoration: InputDecoration(
                labelText: 'Cost price (VND, optional)',
                errorText: _apiError('cost_price'),
              ),
            ),
            const SizedBox(height: 8),
            DropdownButtonFormField<int>(
              key: const Key('product-vat'),
              initialValue: _vatRate,
              decoration: InputDecoration(
                labelText: 'VAT (included in price)',
                errorText: _apiError('vat_rate'),
              ),
              items: [
                for (final r in const [0, 5, 8, 10])
                  DropdownMenuItem(value: r, child: Text('$r%')),
              ],
              onChanged: canSave
                  ? (v) => setState(() => _vatRate = v ?? _vatRate)
                  : null,
            ),
            _lookup(
              label: 'Category',
              field: 'category_id',
              items: ref.watch(categoriesControllerProvider).valueOrNull,
              value: _categoryId,
              onChanged: (v) => setState(() => _categoryId = v),
            ),
            _lookup(
              label: 'Brand',
              field: 'brand_id',
              items: ref.watch(brandsControllerProvider).valueOrNull,
              value: _brandId,
              onChanged: (v) => setState(() => _brandId = v),
            ),
            _lookup(
              label: 'Unit',
              field: 'unit_id',
              items: ref.watch(unitsControllerProvider).valueOrNull,
              value: _unitId,
              onChanged: (v) => setState(() => _unitId = v),
            ),
            TextFormField(
              controller: _description,
              enabled: canSave,
              maxLines: 3,
              decoration: InputDecoration(
                labelText: 'Description',
                errorText: _apiError('description'),
              ),
            ),
            SwitchListTile(
              contentPadding: EdgeInsets.zero,
              title: const Text('Track inventory'),
              value: _trackInventory,
              onChanged: canSave
                  ? (v) => setState(() => _trackInventory = v)
                  : null,
            ),
            SwitchListTile(
              contentPadding: EdgeInsets.zero,
              title: const Text('Active'),
              value: _active,
              onChanged: canSave ? (v) => setState(() => _active = v) : null,
            ),
            if (_error != null)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 8),
                child: Text(
                  _error!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              ),
            if (_isEdit)
              ProductVariantsSection(
                productId: _p!.id,
                canEdit: user?.can('products.update') ?? false,
              ),
          ],
        ),
      ),
      // Always visible, independent of the form's scroll position.
      bottomNavigationBar: canSave
          ? SafeArea(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: FilledButton(
                  onPressed: _saving ? null : _submit,
                  child: _saving
                      ? const SizedBox(
                          height: 20,
                          width: 20,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : const Text('Save'),
                ),
              ),
            )
          : null,
    );
  }
}
