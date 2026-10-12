import '../../../core/network/paginated.dart';
import '../../orders/domain/order.dart';
import 'customer.dart';
import 'customer_history.dart';

abstract class CustomerRepository {
  Future<Paginated<Customer>> list({String? query, int page = 1});
  Future<Customer> create(CustomerInput input);
  Future<Customer> update(int id, CustomerInput input);
  Future<void> delete(int id);

  /// Purchase history: the customer's orders, newest first (stores the user can access).
  Future<Paginated<Order>> orders(int customerId, {int page = 1});

  Future<CustomerSummary> summary(int customerId);
}
