import 'package:flutter/material.dart';

import '../../core/network/paged_list.dart';
import '../../core/l10n/locale_controller.dart';

/// A list that loads the next page by itself when its end comes into view (also when the first page does
/// not fill a tall window), and offers a retry when that fails.
class PagedListView<T> extends StatelessWidget {
  const PagedListView({
    super.key,
    required this.list,
    required this.onLoadMore,
    required this.onRetry,
    required this.itemBuilder,
  });

  final PagedList<T> list;
  final VoidCallback onLoadMore;
  final VoidCallback onRetry;
  final Widget Function(BuildContext context, T item) itemBuilder;

  @override
  Widget build(BuildContext context) {
    final footer = list.hasMore ? 1 : 0;
    return ListView.separated(
      physics: const AlwaysScrollableScrollPhysics(),
      itemCount: list.items.length + footer,
      separatorBuilder: (_, _) => const Divider(height: 1),
      itemBuilder: (context, i) {
        if (i < list.items.length) return itemBuilder(context, list.items[i]);

        if (list.loadMoreFailed) {
          return Padding(
            padding: const EdgeInsets.all(12),
            child: Center(
              child: TextButton(
                key: const Key('paged-retry'),
                onPressed: onRetry,
                child: Text(context.l10n.pagedLoadMoreFailed),
              ),
            ),
          );
        }
        // The footer is only built when it is on screen: that is the moment to fetch.
        WidgetsBinding.instance.addPostFrameCallback((_) => onLoadMore());
        return const Padding(
          key: Key('paged-loading'),
          padding: EdgeInsets.all(16),
          child: Center(child: CircularProgressIndicator(strokeWidth: 2)),
        );
      },
    );
  }
}
