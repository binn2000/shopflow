import '../../../core/network/paginated.dart';
import 'customer.dart';

abstract class CustomerRepository {
  Future<Paginated<Customer>> list({String? query, int page = 1});
  Future<Customer> create(CustomerInput input);
  Future<Customer> update(int id, CustomerInput input);
  Future<void> delete(int id);
}
