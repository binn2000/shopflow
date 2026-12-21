import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/supplier.dart';
import 'purchasing_controller.dart';
import 'supplier_form_dialog.dart';
import '../../../core/l10n/locale_controller.dart';

class SuppliersPage extends ConsumerWidget {
  const SuppliersPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final state = ref.watch(suppliersControllerProvider);
    final controller = ref.read(suppliersControllerProvider.notifier);
    // UI hint only — the API enforces suppliers.manage.
    final canManage =
        ref
            .watch(authControllerProvider)
            .valueOrNull
            ?.can('suppliers.manage') ??
        false;

    final canSeePayables =
        ref.watch(authControllerProvider).valueOrNull?.can('payables.view') ??
        false;

    return Scaffold(
      appBar: AppBar(
        title: Text(context.l10n.navSuppliers),
        actions: [
          if (canSeePayables)
            IconButton(
              key: const Key('suppliers-payables'),
              tooltip: context.l10n.supplierPayablesTooltip,
              icon: const Icon(Icons.account_balance_wallet_outlined),
              onPressed: () => context.push('/payables'),
            ),
        ],
      ),
      floatingActionButton: canManage
          ? FloatingActionButton(
              tooltip: context.l10n.supplierNewTooltip,
              onPressed: () => showDialog<Supplier>(
                context: context,
                builder: (_) => SupplierFormDialog(onSubmit: controller.create),
              ),
              child: const Icon(Icons.add_business_outlined),
            )
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
            child: TextField(
              key: const Key('supplier-search'),
              decoration: InputDecoration(
                prefixIcon: const Icon(Icons.search),
                hintText: context.l10n.supplierSearchHint,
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
                        icon: Icons.business_outlined,
                        text: context.l10n.supplierEmpty,
                      )
                    : ListView.separated(
                        physics: const AlwaysScrollableScrollPhysics(),
                        itemCount: items.length,
                        separatorBuilder: (_, _) => const Divider(height: 1),
                        itemBuilder: (context, i) {
                          final s = items[i];
                          return ListTile(
                            title: Text(s.name),
                            subtitle: Text(
                              [?s.contactName, ?s.phone, ?s.code].join(' · '),
                            ),
                            trailing: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                if (!s.isActive)
                                  Text(context.l10n.supplierInactive),
                                if (canSeePayables)
                                  IconButton(
                                    key: ValueKey('supplier-account-${s.id}'),
                                    tooltip: context.l10n.supplierAccount,
                                    icon: const Icon(
                                      Icons.account_balance_wallet_outlined,
                                    ),
                                    onPressed: () =>
                                        context.push('/payables/${s.id}'),
                                  ),
                              ],
                            ),
                            onTap: canManage
                                ? () => showDialog<Supplier>(
                                    context: context,
                                    builder: (_) => SupplierFormDialog(
                                      supplier: s,
                                      onSubmit: (input) =>
                                          controller.save(s.id, input),
                                    ),
                                  )
                                : null,
                          );
                        },
                      ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
