import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/locale_controller.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/utils/money.dart';
import '../../../shared/widgets/paged_list_view.dart';
import '../../../shared/widgets/state_message.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/order.dart';
import '../domain/review_flag.dart';
import 'orders_controller.dart';
import 'orders_page.dart';

/// Offline sales flagged by the server that a manager still has to check (ADR-035).
class ReviewQueuePage extends ConsumerWidget {
  const ReviewQueuePage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final stores = ref.watch(authControllerProvider).valueOrNull?.stores ?? [];
    final storeId = ref.watch(orderStoreProvider);
    final appBar = AppBar(title: Text(context.l10n.navReviews));
    if (storeId == null) {
      return Scaffold(
        appBar: appBar,
        body: StateMessage(
          icon: Icons.store_outlined,
          text: context.l10n.posNotAssigned,
        ),
      );
    }
    final list = ref.watch(reviewQueueProvider(storeId));

    return Scaffold(
      appBar: appBar,
      body: Column(
        children: [
          if (stores.length > 1)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
              child: DropdownButtonFormField<int>(
                key: const Key('review-store'),
                initialValue: storeId,
                decoration: InputDecoration(
                  labelText: context.l10n.commonStore,
                ),
                items: [
                  for (final s in stores)
                    DropdownMenuItem(value: s.id, child: Text(s.name)),
                ],
                onChanged: (id) =>
                    ref.read(orderStoreProvider.notifier).state = id,
              ),
            ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () => ref.refresh(reviewQueueProvider(storeId).future),
              child: list.when(
                loading: () => const Center(child: CircularProgressIndicator()),
                error: (e, _) => StateMessage(
                  icon: Icons.error_outline,
                  text: e is ApiException
                      ? e.message
                      : context.l10n.commonSomethingWentWrong,
                  actionLabel: context.l10n.commonRetry,
                  onAction: () => ref.invalidate(reviewQueueProvider(storeId)),
                ),
                data: (orders) => orders.items.isEmpty
                    ? StateMessage(
                        icon: Icons.task_alt,
                        text: context.l10n.reviewsEmpty,
                      )
                    : PagedListView<Order>(
                        list: orders,
                        onLoadMore: () => ref
                            .read(reviewQueueProvider(storeId).notifier)
                            .loadMore(),
                        onRetry: () => ref
                            .read(reviewQueueProvider(storeId).notifier)
                            .retryLoadMore(),
                        itemBuilder: (context, o) => ListTile(
                          key: ValueKey('review-${o.id}'),
                          leading: const Icon(Icons.flag_outlined),
                          title: Text('${o.code} · ${formatVnd(o.total)}'),
                          subtitle: Text(
                            [
                              formatDateTime(o.createdAt),
                              for (final f in o.reviewFlags)
                                reviewFlagLabel(context.l10n, f),
                            ].join(' · '),
                          ),
                          trailing: const Icon(Icons.chevron_right),
                          onTap: () => context.push('/orders/$storeId/${o.id}'),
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
