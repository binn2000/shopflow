import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/features/products/data/product_remote_data_source.dart';
import 'package:mobile/features/products/data/product_repository_impl.dart';

class _FakeRemote extends ProductRemoteDataSource {
  _FakeRemote() : super(Dio());
  String? lastCode;

  @override
  Future<Map<String, dynamic>> lookup(String code) async {
    lastCode = code;
    if (code != '8930000000019') {
      throw const ApiException(message: 'Resource not found.', statusCode: 404);
    }
    return {
      'id': 10,
      'name': 'Can 330ml',
      'sku': 'COKE-330',
      'barcode': code,
      'price': 12000,
      'is_default': true,
      'product': {'id': 1, 'name': 'Coca-Cola', 'track_inventory': true},
    };
  }
}

void main() {
  test('lookupByCode returns the sellable variant', () async {
    final remote = _FakeRemote();
    final repo = ProductRepositoryImpl(remote);

    final hit = await repo.lookupByCode('8930000000019');
    expect(hit.variant.sku, 'COKE-330');
    expect(hit.productName, 'Coca-Cola');
    expect(hit.unitName, isNull);
  });

  test('lookupByCode surfaces 404 as ApiException', () async {
    final repo = ProductRepositoryImpl(_FakeRemote());

    await expectLater(
      repo.lookupByCode('NOPE'),
      throwsA(isA<ApiException>().having((e) => e.statusCode, 'status', 404)),
    );
  });
}
