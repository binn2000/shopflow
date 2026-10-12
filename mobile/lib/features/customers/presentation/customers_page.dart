import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/customer.dart';
import 'customer_form_dialog.dart';
import 'customers_controller.dart';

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
      appBar: AppBar(title: const Text('Customers')),
      floatingActionButton: canCreate
          ? FloatingActionButton(
              tooltip: 'New customer',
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
              decoration: const InputDecoration(
                prefixIcon: Icon(Icons.search),
                hintText: 'Name, phone or email',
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
                        icon: Icons.people_outline,
                        text: 'No customers found',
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
                                          tooltip: 'Purchase history',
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
                                          tooltip: 'Delete',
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
        title: const Text('Delete customer?'),
        content: Text('"${c.name}" will be removed.'),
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
      await controller.delete(c.id);
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
  }
}
