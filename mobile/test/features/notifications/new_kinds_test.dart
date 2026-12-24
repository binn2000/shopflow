import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/notifications/domain/app_notification.dart';
import 'package:mobile/features/online_orders/domain/online_order.dart';

void main() {
  AppNotification of(String kind, Map<String, dynamic> data) =>
      AppNotification.fromJson({
        'id': '1',
        'kind': kind,
        'title': 't',
        'body': 'b',
        'data': data,
        'created_at': '2026-12-23T00:00:00Z',
      });

  test('cash and payment notifications lead to their screens', () {
    expect(
      of('cash_difference', {'store_id': 2, 'cash_shift_id': 7}).route,
      '/cash/2/7',
    );
    expect(of('payment_unmatched', {'store_id': 2}).route, '/online-orders');
  });

  test('a web order carries its delivery area', () {
    final order = OnlineOrder.fromJson({
      'id': 1,
      'code': 'WEB-000001',
      'status': 'pending',
      'fulfilment': 'delivery',
      'customer_name': 'Lan',
      'phone': '0912000111',
      'amount_due': 35000,
      'delivery_fee': 15000,
      'delivery_area': 'Center',
      'payment_method': 'cash',
      'created_at': '2026-12-23T00:00:00Z',
    });
    expect(order.deliveryArea, 'Center');
  });
}
