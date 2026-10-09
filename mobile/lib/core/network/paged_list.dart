import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'paginated.dart';

/// The pages loaded so far of a server-paginated list ("load more" instead of a fixed first page).
class PagedList<T> {
  const PagedList({
    required this.items,
    required this.page,
    required this.hasMore,
    this.loadMoreFailed = false,
  });

  factory PagedList.fromPage(
    Paginated<T> page, {
    List<T> previous = const [],
  }) => PagedList(
    items: [...previous, ...page.items],
    page: page.currentPage,
    hasMore: page.hasMore,
  );

  final List<T> items;
  final int page;
  final bool hasMore;

  /// The last "load more" failed: the list shows a retry button instead of spinning forever.
  final bool loadMoreFailed;

  PagedList<T> withFailure() => PagedList(
    items: items,
    page: page,
    hasMore: hasMore,
    loadMoreFailed: true,
  );
}

/// First page, refresh and "load more" for an `AsyncNotifier<PagedList<T>>`: the notifier only says how to
/// fetch a page. Concurrent loads are ignored; a failed "load more" keeps the items and marks the list.
mixin PagedLoading<T> {
  /// Provided by the Riverpod notifier this mixin is applied to.
  AsyncValue<PagedList<T>> get state;
  set state(AsyncValue<PagedList<T>> value);

  bool _loadingMore = false;

  Future<Paginated<T>> fetchPage(int page);

  Future<PagedList<T>> loadFirstPage() async =>
      PagedList.fromPage(await fetchPage(1));

  Future<void> refresh() async {
    state = AsyncLoading<PagedList<T>>().copyWithPrevious(state);
    state = await AsyncValue.guard(loadFirstPage);
  }

  Future<void> loadMore() async {
    final current = state.valueOrNull;
    if (current == null || !current.hasMore || _loadingMore) return;
    _loadingMore = true;
    try {
      final next = await fetchPage(current.page + 1);
      state = AsyncData(PagedList.fromPage(next, previous: current.items));
    } on Object {
      state = AsyncData(current.withFailure());
    } finally {
      _loadingMore = false;
    }
  }

  /// Retry after a failed "load more".
  Future<void> retryLoadMore() async {
    final current = state.valueOrNull;
    if (current == null) return;
    state = AsyncData(
      PagedList(
        items: current.items,
        page: current.page,
        hasMore: current.hasMore,
      ),
    );
    await loadMore();
  }
}
