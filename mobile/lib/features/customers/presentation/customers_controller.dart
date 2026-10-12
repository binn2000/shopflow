import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../../../core/network/paged_list.dart';
import '../../../core/network/paginated.dart';
import '../../orders/domain/order.dart';
import '../data/customer_repository_impl.dart';
import '../domain/customer.dart';
import '../domain/customer_history.dart';
import '../domain/customer_repository.dart';

final customerRepositoryProvider = Provider<CustomerRepository>(
  (ref) => CustomerRepositoryImpl(ref.watch(dioProvider)),
);

final customersControllerProvider =
    AsyncNotifierProvider<CustomersController, List<Customer>>(
      CustomersController.new,
    );

class CustomersController extends AsyncNotifier<List<Customer>> {
  CustomerRepository get _repo => ref.read(customerRepositoryProvider);
  String? _query;

  @override
  Future<List<Customer>> build() => _load();

  Future<List<Customer>> _load() async =>
      (await _repo.list(query: _query)).items;

  Future<void> search(String query) async {
    _query = query;
    await refresh();
  }

  Future<void> refresh() async {
    state = const AsyncLoading<List<Customer>>().copyWithPrevious(state);
    state = await AsyncValue.guard(_load);
  }

  /// Mutations throw ApiException so the form can show field errors.
  Future<Customer> create(CustomerInput input) async {
    final c = await _repo.create(input);
    await refresh();
    return c;
  }

  Future<Customer> save(int id, CustomerInput input) async {
    final c = await _repo.update(id, input);
    await refresh();
    return c;
  }

  Future<void> delete(int id) async {
    await _repo.delete(id);
    await refresh();
  }
}

/// Purchase history of one customer, loaded page by page.
final customerOrdersProvider = AsyncNotifierProvider.autoDispose
    .family<CustomerOrdersNotifier, PagedList<Order>, int>(
      CustomerOrdersNotifier.new,
    );

class CustomerOrdersNotifier
    extends AutoDisposeFamilyAsyncNotifier<PagedList<Order>, int>
    with PagedLoading<Order> {
  @override
  Future<PagedList<Order>> build(int arg) => loadFirstPage();

  @override
  Future<Paginated<Order>> fetchPage(int page) =>
      ref.read(customerRepositoryProvider).orders(arg, page: page);
}

final customerSummaryProvider = FutureProvider.autoDispose
    .family<CustomerSummary, int>(
      (ref, id) => ref.watch(customerRepositoryProvider).summary(id),
    );
