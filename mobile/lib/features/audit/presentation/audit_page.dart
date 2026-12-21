import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../shared/widgets/paged_list_view.dart';
import '../../../shared/widgets/state_message.dart';
import '../../orders/presentation/orders_page.dart' show formatDateTime;
import '../domain/audit_log.dart';
import 'audit_controller.dart';
import '../../../core/l10n/locale_controller.dart';

/// Who did what, when (Owner only). Read-only: entries cannot be edited or deleted.
class AuditPage extends ConsumerStatefulWidget {
  const AuditPage({super.key});

  @override
  ConsumerState<AuditPage> createState() => _AuditPageState();
}

class _AuditPageState extends ConsumerState<AuditPage> {
  final _search = TextEditingController();
  String _query = '';
  String? _event;

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final filter = (query: _query, event: _event);
    final list = ref.watch(auditListProvider(filter));
    final events = ref.watch(auditEventsProvider).valueOrNull ?? const [];

    return Scaffold(
      appBar: AppBar(title: Text(context.l10n.navAuditLog)),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
            child: TextField(
              key: const Key('audit-search'),
              controller: _search,
              decoration: InputDecoration(
                prefixIcon: const Icon(Icons.search),
                hintText: context.l10n.auditSearchHint,
              ),
              textInputAction: TextInputAction.search,
              onSubmitted: (v) => setState(() => _query = v.trim()),
            ),
          ),
          if (events.isNotEmpty)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
              child: DropdownButtonFormField<String?>(
                key: const Key('audit-event'),
                initialValue: _event,
                isExpanded: true,
                decoration: InputDecoration(labelText: context.l10n.auditEvent),
                items: [
                  DropdownMenuItem(
                    value: null,
                    child: Text(context.l10n.auditAllEvents),
                  ),
                  for (final e in events)
                    DropdownMenuItem(value: e.value, child: Text(e.label)),
                ],
                onChanged: (v) => setState(() => _event = v),
              ),
            ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () => ref.refresh(auditListProvider(filter).future),
              child: list.when(
                loading: () => const Center(child: CircularProgressIndicator()),
                error: (e, _) => StateMessage(
                  icon: Icons.error_outline,
                  text: e is ApiException
                      ? e.message
                      : context.l10n.commonSomethingWentWrong,
                  actionLabel: context.l10n.commonRetry,
                  onAction: () => ref.invalidate(auditListProvider(filter)),
                ),
                data: (entries) => entries.items.isEmpty
                    ? StateMessage(
                        icon: Icons.history,
                        text: context.l10n.auditEmpty,
                      )
                    : PagedListView<AuditEntry>(
                        list: entries,
                        onLoadMore: () => ref
                            .read(auditListProvider(filter).notifier)
                            .loadMore(),
                        onRetry: () => ref
                            .read(auditListProvider(filter).notifier)
                            .retryLoadMore(),
                        itemBuilder: (context, e) => ListTile(
                          key: ValueKey('audit-${e.id}'),
                          title: Text(e.summary),
                          subtitle: Text(
                            [
                              formatDateTime(e.createdAt),
                              e.actor ?? context.l10n.auditSystem,
                              if (e.storeName != null) e.storeName!,
                            ].join(' · '),
                          ),
                          trailing: Text(
                            e.event,
                            style: Theme.of(context).textTheme.bodySmall,
                          ),
                          onTap: () => showDialog<void>(
                            context: context,
                            builder: (_) => _AuditDetail(e),
                          ),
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

class _AuditDetail extends StatelessWidget {
  const _AuditDetail(this.entry);
  final AuditEntry entry;

  static String _json(Map<String, dynamic> v) =>
      const JsonEncoder.withIndent('  ').convert(v);

  @override
  Widget build(BuildContext context) {
    Widget block(String title, Map<String, dynamic> values) => values.isEmpty
        ? const SizedBox.shrink()
        : Padding(
            padding: const EdgeInsets.only(top: 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: Theme.of(context).textTheme.labelLarge),
                SelectableText(
                  _json(values),
                  style: const TextStyle(fontFamily: 'monospace', fontSize: 12),
                ),
              ],
            ),
          );
    return AlertDialog(
      key: const Key('audit-detail'),
      title: Text(entry.summary),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('${entry.event} · ${entry.actor ?? context.l10n.auditSystem}'),
            if (entry.ipAddress != null)
              Text(context.l10n.auditIp(entry.ipAddress!)),
            block(context.l10n.auditBefore, entry.oldValues),
            block(context.l10n.auditAfter, entry.newValues),
            block(context.l10n.auditContext, entry.context),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: Text(context.l10n.commonClose),
        ),
      ],
    );
  }
}
