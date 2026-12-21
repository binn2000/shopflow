import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/paged_list_view.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/staff.dart';
import 'staff_controller.dart';
import 'staff_form_dialog.dart';
import '../../../core/l10n/locale_controller.dart';

/// The company's staff (users.view to look, users.manage to add, edit, deactivate and delete).
class StaffPage extends ConsumerStatefulWidget {
  const StaffPage({super.key});

  @override
  ConsumerState<StaffPage> createState() => _StaffPageState();
}

class _StaffPageState extends ConsumerState<StaffPage> {
  final _search = TextEditingController();
  String _query = '';
  String? _role;

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final me = ref.watch(authControllerProvider).valueOrNull;
    final canManage = me?.can('users.manage') ?? false;
    final filter = (query: _query, role: _role);
    final list = ref.watch(staffListProvider(filter));
    final roles = ref.watch(staffRolesProvider).valueOrNull ?? const [];

    return Scaffold(
      appBar: AppBar(title: Text(context.l10n.navStaff)),
      floatingActionButton: canManage
          ? FloatingActionButton(
              key: const Key('staff-new'),
              tooltip: context.l10n.staffNewTooltip,
              onPressed: () => showDialog<StaffMember>(
                context: context,
                builder: (_) => const StaffFormDialog(),
              ),
              child: const Icon(Icons.person_add_alt),
            )
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
            child: TextField(
              key: const Key('staff-search'),
              controller: _search,
              decoration: InputDecoration(
                prefixIcon: const Icon(Icons.search),
                hintText: context.l10n.staffSearchHint,
              ),
              textInputAction: TextInputAction.search,
              onSubmitted: (v) => setState(() => _query = v.trim()),
            ),
          ),
          if (roles.isNotEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              child: Wrap(
                spacing: 8,
                children: [
                  ChoiceChip(
                    label: Text(context.l10n.commonAll),
                    selected: _role == null,
                    onSelected: (_) => setState(() => _role = null),
                  ),
                  for (final r in roles)
                    ChoiceChip(
                      key: ValueKey('staff-filter-${r.name}'),
                      label: Text(r.localized(context.l10n)),
                      selected: _role == r.name,
                      onSelected: (_) => setState(() => _role = r.name),
                    ),
                ],
              ),
            ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () => ref.refresh(staffListProvider(filter).future),
              child: list.when(
                loading: () => const Center(child: CircularProgressIndicator()),
                error: (e, _) => StateMessage(
                  icon: Icons.error_outline,
                  text: e is ApiException
                      ? e.message
                      : context.l10n.commonSomethingWentWrong,
                  actionLabel: context.l10n.commonRetry,
                  onAction: () => ref.invalidate(staffListProvider(filter)),
                ),
                data: (page) => page.items.isEmpty
                    ? StateMessage(
                        icon: Icons.people_outline,
                        text: context.l10n.staffEmpty,
                      )
                    : PagedListView<StaffMember>(
                        list: page,
                        onLoadMore: () => ref
                            .read(staffListProvider(filter).notifier)
                            .loadMore(),
                        onRetry: () => ref
                            .read(staffListProvider(filter).notifier)
                            .retryLoadMore(),
                        itemBuilder: (context, m) => _tile(context, m, me?.id),
                      ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _tile(BuildContext context, StaffMember m, int? myId) {
    final canManage =
        ref.read(authControllerProvider).valueOrNull?.can('users.manage') ??
        false;
    return ListTile(
      key: ValueKey('staff-${m.id}'),
      title: Row(
        children: [
          Flexible(child: Text(m.name)),
          if (!m.isActive) ...[
            const SizedBox(width: 8),
            Chip(
              key: const Key('staff-inactive'),
              label: Text(context.l10n.stockInactive),
              visualDensity: VisualDensity.compact,
            ),
          ],
        ],
      ),
      subtitle: Text(
        [
          m.email,
          m.roles.map((r) => r.localized(context.l10n)).join(', '),
          if (m.accessAll)
            context.l10n.staffAllStores
          else if (m.stores.isNotEmpty)
            m.stores.map((s) => s.name).join(', '),
        ].join(' · '),
      ),
      trailing: canManage && m.id != myId
          ? PopupMenuButton<String>(
              key: ValueKey('staff-menu-${m.id}'),
              onSelected: (v) => switch (v) {
                'edit' => _edit(context, m),
                'toggle' => _toggle(context, m),
                _ => _delete(context, m),
              },
              itemBuilder: (_) => [
                PopupMenuItem(
                  value: 'edit',
                  child: Text(context.l10n.commonEdit),
                ),
                PopupMenuItem(
                  value: 'toggle',
                  child: Text(
                    m.isActive
                        ? context.l10n.staffDeactivate
                        : context.l10n.staffActivate,
                  ),
                ),
                PopupMenuItem(
                  value: 'delete',
                  child: Text(context.l10n.commonDelete),
                ),
              ],
            )
          : null,
      onTap: canManage ? () => _edit(context, m) : null,
    );
  }

  Future<void> _edit(BuildContext context, StaffMember m) =>
      showDialog<StaffMember>(
        context: context,
        builder: (_) => StaffFormDialog(member: m),
      );

  Future<void> _toggle(BuildContext context, StaffMember m) async {
    final messenger = ScaffoldMessenger.of(context);
    final l10n = context.l10n;
    try {
      await ref
          .read(staffActionsProvider)
          .update(
            m.id,
            StaffInput(
              name: m.name,
              email: m.email,
              roles: [for (final r in m.roles) r.name],
              storeIds: [for (final s in m.stores) s.id],
              isActive: !m.isActive,
            ),
          );
      messenger.showSnackBar(
        SnackBar(
          content: Text(
            m.isActive
                ? l10n.staffWasDeactivated(m.name)
                : l10n.staffActiveAgain(m.name),
          ),
        ),
      );
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
  }

  Future<void> _delete(BuildContext context, StaffMember m) async {
    final messenger = ScaffoldMessenger.of(context);
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(ctx.l10n.staffDeleteQ),
        content: Text(ctx.l10n.staffDeleteBody(m.name)),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: Text(ctx.l10n.commonCancel),
          ),
          FilledButton(
            key: const Key('staff-delete-confirm'),
            onPressed: () => Navigator.pop(ctx, true),
            child: Text(ctx.l10n.commonDelete),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await ref.read(staffActionsProvider).delete(m.id);
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    }
  }
}
