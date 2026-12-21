import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/customer.dart';
import 'customer_form_dialog.dart';
import 'customers_controller.dart';
import '../../../core/l10n/locale_controller.dart';

class CustomersPage extends ConsumerWidget {
  const CustomersPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final state = ref.watch(customersControllerProvider);
    final controller = ref.read(customersControllerProvider.notifier);
    final user = ref.watch(authControllerProvider).valueOrNull;
    // UI hints only — the API enforces customers.* permissions.
    final canCreate = user?.can('customers.create') ?? false;
    final canUpdate = user?.can('customers.update') ?? false;
    final canDelete = user?.can('customers.delete') ?? false;
    final canSeeHistory = user?.can('orders.view') ?? false;

    return Scaffold(
      appBar: AppBar(title: Text(context.l10n.navCustomers)),
      floatingActionButton: canCreate
          ? FloatingActionButton(
              tooltip: context.l10n.custNewTooltip,
              onPressed: () => showDialog<Customer>(
                context: context,
                builder: (_) => CustomerFormDialog(onSubmit: controller.create),
              ),
              child: const Icon(Icons.person_add_alt),
            )
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
            child: TextField(
              key: const Key('customer-search'),
              decoration: InputDecoration(
                prefixIcon: const Icon(Icons.search),
                hintText: context.l10n.custSearchHint,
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
                        icon: Icons.people_outline,
                        text: context.l10n.custEmpty,
                      )
                    : ListView.separated(
                        physics: const AlwaysScrollableScrollPhysics(),
                        itemCount: items.length,
                        separatorBuilder: (_, _) => const Divider(height: 1),
                        itemBuilder: (context, i) {
                          final c = items[i];
                          return ListTile(
                            title: Text(c.name),
                            subtitle: Text(
                              [?c.phone, ?c.email, ?c.code].join(' · '),
                            ),
                            onTap: canUpdate
                                ? () => showDialog<Customer>(
                                    context: context,
                                    builder: (_) => CustomerFormDialog(
                                      customer: c,
                                      onSubmit: (input) =>
                                          controller.save(c.id, input),
                                    ),
                                  )
                                : null,
                            trailing: (canSeeHistory || canDelete)
                                ? Row(
                                    mainAxisSize: MainAxisSize.min,
                                    children: [
                                      if (canSeeHistory)
                                        IconButton(
                                          key: ValueKey(
                                            'customer-history-${c.id}',
                                          ),
                                          tooltip: context.l10n.custHistoryTip,
                                          icon: const Icon(
                                            Icons.receipt_long_outlined,
                                          ),
                                          onPressed: () => context.push(
                                            '/customers/${c.id}/history',
                                            extra: c.name,
                                          ),
                                        ),
                                      if (canDelete)
                                        IconButton(
                                          tooltip:
                                              context.l10n.commonDeleteTooltip,
                                          icon: const Icon(
                                            Icons.delete_outline,
                                          ),
                                          onPressed: () => _confirmDelete(
                                            context,
                                            c,
                                            controller,
                                          ),
                                        ),
                                    ],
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

  Future<void> _confirmDelete(
    BuildContext context,
    Customer c,
    CustomersController controller,
  ) async {
    final messenger = ScaffoldMessenger.of(context);
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(ctx.l10n.custDeleteQ),
        content: Text(ctx.l10n.catWillBeRemoved(c.name)),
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
      await controller.delete(c.id);
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
  }
}
