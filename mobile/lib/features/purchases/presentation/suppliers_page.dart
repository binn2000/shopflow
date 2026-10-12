import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/supplier.dart';
import 'purchasing_controller.dart';
import 'supplier_form_dialog.dart';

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
        title: const Text('Suppliers'),
        actions: [
          if (canSeePayables)
            IconButton(
              key: const Key('suppliers-payables'),
              tooltip: 'Supplier payables',
              icon: const Icon(Icons.account_balance_wallet_outlined),
              onPressed: () => context.push('/payables'),
            ),
        ],
      ),
      floatingActionButton: canManage
          ? FloatingActionButton(
              tooltip: 'New supplier',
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
              decoration: const InputDecoration(
                prefixIcon: Icon(Icons.search),
                hintText: 'Name, contact, phone or tax code',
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
                  text: e is ApiException ? e.message : 'Something went wrong',
                  actionLabel: 'Retry',
                  onAction: controller.refresh,
                ),
                data: (items) => items.isEmpty
                    ? const StateMessage(
                        icon: Icons.business_outlined,
                        text: 'No suppliers found',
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
                                if (!s.isActive) const Text('Inactive'),
                                if (canSeePayables)
                                  IconButton(
                                    key: ValueKey('supplier-account-${s.id}'),
                                    tooltip: 'Account',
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
