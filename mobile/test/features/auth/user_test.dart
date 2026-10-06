import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/auth/domain/user.dart';

void main() {
  test('parses roles, permissions and stores from /auth/me', () {
    final user = User.fromJson({
      'id': 4,
      'name': 'Demo Cashier',
      'email': 'cashier@shopflow.test',
      'company_id': 1,
      'roles': ['cashier'],
      'permissions': ['products.view', 'orders.create'],
      'stores': [
        {'id': 1, 'name': 'Main Store', 'code': 'MAIN', 'company_id': 1},
      ],
    });

    expect(user.roles, ['cashier']);
    expect(user.can('orders.create'), isTrue);
    expect(user.can('products.delete'), isFalse);
    expect(user.stores.single.code, 'MAIN');
    expect(user.companyId, 1);
  });

  test('tolerates missing authorization fields', () {
    final user = User.fromJson({'id': 1, 'name': 'A', 'email': 'a@b.c'});

    expect(user.permissions, isEmpty);
    expect(user.stores, isEmpty);
    expect(user.companyId, isNull);
  });
}
