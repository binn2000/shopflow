import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/features/auth/domain/user.dart';
import 'package:mobile/features/auth/presentation/auth_controller.dart';
import 'package:mobile/features/offline/data/offline_store.dart';
import 'package:mobile/features/offline/data/offline_sync.dart';
import 'package:mobile/features/offline/domain/pending_sale.dart';
import 'package:mobile/features/offline/presentation/offline_controller.dart';
import 'package:mobile/features/offline/presentation/offline_providers.dart';
import 'package:mobile/features/orders/domain/order.dart';
import 'package:mobile/features/pos/data/pos_repository.dart';
import 'package:mobile/features/pos/domain/cart.dart';
import 'package:mobile/features/pos/domain/pricing.dart';
import 'package:mobile/features/pos/presentation/cart_controller.dart';
import 'package:mobile/features/products/domain/product_variant.dart';
import 'package:sembast/sembast_memory.dart';

import '../auth/fakes.dart';

Map<String, dynamic> _variant(
  int id,
  String sku, {
  String? barcode,
  int price = 10000,
}) => {
  'id': id,
  'product_id': id,
  'name': 'Default',
  'sku': sku,
  'barcode': barcode,
  'price': price,
  'is_active': true,
  'product': {
    'id': id,
    'name': 'Product $id',
    'track_inventory': true,
    'vat_rate': 10,
    'unit': null,
    'category': null,
  },
};

PendingSale _sale(
  String key, {
  int userId = 1,
  DateTime? soldAt,
  PendingStatus status = PendingStatus.pending,
}) => PendingSale(
  saleKey: key,
  userId: userId,
  storeId: 1,
  soldAt: soldAt ?? DateTime(2026, 12, 21, 9),
  total: 10000,
  status: status,
  body: {
    'lines': [
      {
        'product_variant_id': 1,
        'quantity': 1,
        'unit_price': 10000,
        'vat_rate': 10,
      },
    ],
    'expected_total': 10000,
    'payments': [
      {'method': 'cash', 'amount': 10000},
    ],
    'offline': true,
    'sold_at': '2026-12-21T02:00:00.000Z',
  },
  receipt: {
    'store_name': 'Main',
    'cashier_name': 'C',
    'customer_name': null,
    'subtotal': 10000,
    'line_discount_total': 0,
    'order_discount': 0,
    'vat_total': 909,
    'change_due': 0,
    'items': [
      {
        'variant_id': 1,
        'product_name': 'Coke',
        'variant_name': 'Default',
        'sku': 'COKE',
        'unit_price': 10000,
        'quantity': 1,
        'line_discount': 0,
        'total': 10000,
        'vat_rate': 10,
      },
    ],
    'payments': [
      {
        'method': 'cash',
        'amount': 10000,
        'tendered': 10000,
        'change': 0,
        'reference': null,
      },
    ],
  },
);

Future<SembastOfflineStore> _store() async => SembastOfflineStore(
  await databaseFactoryMemory.openDatabase(
    'store-${DateTime.now().microsecondsSinceEpoch}',
  ),
);

/// A Dio that answers from a script and turns error responses into [ApiException] like the real client does.
class _Script implements HttpClientAdapter {
  _Script(this.answer);
  final (int, Object?) Function(RequestOptions) answer;
  final List<RequestOptions> requests = [];

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<List<int>>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    requests.add(options);
    final (status, body) = answer(options);
    if (status == 0) {
      throw DioException.connectionError(
        requestOptions: options,
        reason: 'offline',
      );
    }
    return ResponseBody.fromString(
      jsonEncode(body),
      status,
      headers: {
        Headers.contentTypeHeader: ['application/json'],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

Dio _dio(_Script script) {
  final dio = Dio(
    BaseOptions(
      baseUrl: 'http://x',
      validateStatus: (s) => s != null && s < 400,
    ),
  )..httpClientAdapter = script;
  dio.interceptors.add(
    InterceptorsWrapper(
      onError: (e, h) => h.reject(
        DioException(
          requestOptions: e.requestOptions,
          response: e.response,
          type: e.type,
          error: ApiException.fromResponseBody(
            e.response?.data,
            e.response?.statusCode,
          ),
        ),
      ),
    ),
  );
  return dio;
}

const _ok = (
  201,
  {'success': true, 'message': 'ok', 'data': <String, dynamic>{}},
);

void main() {
  group('local store', () {
    test('finds a variant by barcode first, then by SKU in any case', () async {
      final store = await _store();
      await store.replaceCatalog([
        _variant(1, 'COKE', barcode: '8934588012105'),
        _variant(2, 'Milk-1L', barcode: 'COKE'),
      ]);

      expect((await store.findByCode('8934588012105'))!.variant.id, 1);
      expect((await store.findByCode('milk-1l'))!.variant.id, 2);
      expect(
        (await store.findByCode('COKE'))!.variant.id,
        2,
      ); // a barcode beats a SKU
      expect(await store.findByCode('nothing'), isNull);
      expect(await store.catalogSize(), 2);

      await store.replaceCatalog([_variant(3, 'NEW')]);
      expect(await store.catalogSize(), 1);
      expect(await store.findByCode('COKE'), isNull);
    });

    test('the queue keeps sales oldest first and survives an update', () async {
      final store = await _store();
      await store.addSale(_sale('b', soldAt: DateTime(2026, 12, 21, 10)));
      await store.addSale(_sale('a', soldAt: DateTime(2026, 12, 21, 9)));
      expect((await store.sales()).map((s) => s.saleKey), ['a', 'b']);

      await store.updateSale(
        (await store.sales()).first.copyWith(
          status: PendingStatus.failed,
          error: 'nope',
        ),
      );
      final first = (await store.sales()).first;
      expect((first.status, first.error), (PendingStatus.failed, 'nope'));
      expect(first.toOrder().code, startsWith('OFF-'));
      expect(first.toOrder().items.single.displayName, 'Coke');

      await store.removeSale('a');
      expect((await store.sales()).map((s) => s.saleKey), ['b']);
    });
  });

  test(
    'the till keeps only what it needs to pick a customer offline',
    () async {
      final store = await _store();
      await store.replaceCustomers([
        {
          'id': 1,
          'code': 'CUS-000001',
          'name': 'Bình',
          'phone': '0987000111',
          'email': 'b@x.vn',
          'address': 'secret',
        },
        {'id': 2, 'code': 'CUS-000002', 'name': 'An', 'phone': null},
      ]);

      expect((await store.searchCustomers('')).map((c) => c.name), [
        'An',
        'Bình',
      ]);
      final hit = (await store.searchCustomers('0987')).single;
      expect((hit.name, hit.email, hit.address), ('Bình', null, null));
      expect((await store.searchCustomers('bìn')).single.id, 1);

      await store.clearCustomers();
      expect(await store.searchCustomers(''), isEmpty);
    },
  );

  group('limits', () {
    final now = DateTime(2026, 12, 21, 12);
    const limits = OfflineLimits(maxHours: 72, maxOrders: 2);

    test('too many sales and too old a sale stop offline selling', () {
      expect(limits.blocking([], now), isNull);
      expect(limits.blocking([_sale('a', soldAt: now)], now), isNull);
      expect(
        limits.blocking([
          _sale('a', soldAt: now),
          _sale('b', soldAt: now),
        ], now),
        OfflineLimit.tooManySales,
      );
      expect(
        limits.blocking([
          _sale('a', soldAt: now.subtract(const Duration(hours: 72))),
        ], now),
        OfflineLimit.tooOld,
      );
      expect(
        limits.blocking([
          _sale('a', soldAt: now.subtract(const Duration(hours: 71))),
        ], now),
        isNull,
      );
    });
  });

  group('sync', () {
    test(
      'sends each sale under its own key, keeps refused ones and stops when the server is out of reach',
      () async {
        final store = await _store();
        for (final (i, k) in ['a', 'b', 'c', 'd'].indexed) {
          await store.addSale(_sale(k, soldAt: DateTime(2026, 12, 21, 9, i)));
        }
        await store.addSale(_sale('other', userId: 2));
        var call = 0;
        final script = _Script((o) {
          call++;
          return switch (call) {
            1 => _ok,
            2 => (
              422,
              {
                'success': false,
                'message': 'The given data was invalid.',
                'errors': {
                  'lines.0.product_variant_id': [
                    'This item is not available for sale.',
                  ],
                },
              },
            ),
            3 => (503, {'success': false, 'message': 'Down'}),
            _ => _ok,
          };
        });

        final report = await OfflineSync(_dio(script), store).syncQueue(1);

        expect(
          (report.sent, report.rejected, report.unreachable),
          (1, 1, true),
        );
        expect(script.requests.map((r) => r.headers['Idempotency-Key']), [
          'a',
          'b',
          'c',
        ]);
        expect(script.requests.first.path, '/stores/1/orders');
        expect((script.requests.first.data as Map)['offline'], true);
        // The clock at the moment of sending, not of selling.
        final sentAt = DateTime.parse(
          (script.requests.first.data as Map)['sent_at'] as String,
        );
        expect(DateTime.now().difference(sentAt).inMinutes, 0);

        final left = {for (final s in await store.sales()) s.saleKey: s};
        expect(left.keys, unorderedEquals(['b', 'c', 'd', 'other']));
        expect(left['b']!.status, PendingStatus.failed);
        expect(left['b']!.error, 'This item is not available for sale.');
        expect(left['c']!.status, PendingStatus.pending);
        expect(left['c']!.attempts, 1);
        expect(left['other']!.attempts, 0); // another user's sale is never sent
      },
    );

    test('a lost connection leaves everything queued', () async {
      final store = await _store();
      await store.addSale(_sale('a'));
      final report = await OfflineSync(
        _dio(_Script((_) => (0, null))),
        store,
      ).syncQueue(1);

      expect((report.sent, report.unreachable), (0, true));
      expect((await store.sales()).single.status, PendingStatus.pending);
    });

    test(
      'refreshCatalog reads every page and replaces the local copy',
      () async {
        final store = await _store();
        final script = _Script((o) {
          final page = o.queryParameters['page'] as int;
          return (
            200,
            {
              'success': true,
              'message': 'ok',
              'data': {
                'items': [_variant(page, 'SKU-$page')],
                'meta': {
                  'current_page': page,
                  'per_page': 1,
                  'total': 2,
                  'last_page': 2,
                },
              },
            },
          );
        });

        expect(await OfflineSync(_dio(script), store).refreshCatalog(), 2);
        expect(await store.catalogSize(), 2);
        expect((await store.findByCode('sku-2'))!.variant.id, 2);
      },
    );
  });

  group('controller', () {
    const user = User(
      id: 1,
      name: 'C',
      email: 'c@x',
      stores: [UserStore(id: 1, name: 'Main', code: 'MAIN')],
    );

    Future<(ProviderContainer, _FailingPos, SembastOfflineStore)> setup({
      bool canOverride = false,
      _Script? script,
    }) async {
      final store = await _store();
      final pos = _FailingPos(canOverride: canOverride);
      final container = ProviderContainer(
        overrides: [
          offlineStoreProvider.overrideWith((_) async => store),
          offlineSyncProvider.overrideWith(
            (_) async =>
                OfflineSync(_dio(script ?? _Script((_) => (0, null))), store),
          ),
          posRepositoryProvider.overrideWithValue(pos),
          authRepositoryProvider.overrideWithValue(
            FakeAuthRepository(restored: user),
          ),
        ],
      );
      addTearDown(container.dispose);
      await container.read(authControllerProvider.future);
      container.read(offlineControllerProvider); // starts it
      await pumpEventQueue();
      return (container, pos, store);
    }

    void fill(ProviderContainer c, {Discount? lineDiscount, int qty = 1}) {
      final cart = c.read(cartControllerProvider.notifier);
      cart.setStore(1);
      // The cart is built through its own API; a line is added the way the scanner adds it.
      cart.add(VariantLookupFake.hit(), quantity: qty);
      if (lineDiscount != null) cart.setLineDiscount(1, lineDiscount);
    }

    test(
      'an unreachable server queues the sale with the prices and the clock of the till',
      () async {
        final (c, pos, store) = await setup();
        fill(c);
        pos.down = true;

        final order = await c.read(offlineControllerProvider.notifier).checkout(
          c.read(cartControllerProvider),
          const [PaymentInput(method: PaymentMethod.cash, amount: 20000)],
        );

        expect(order.code, startsWith('OFF-'));
        expect(order.changeDue, 10000);
        final queued = (await store.sales()).single;
        expect(queued.saleKey, c.read(cartControllerProvider).saleKey);
        expect(queued.body['offline'], true);
        expect(queued.body['sold_at'], isNotNull);
        expect((queued.body['lines'] as List).single['unit_price'], 10000);
        expect(queued.body['expected_total'], 10000);
        expect(c.read(offlineControllerProvider).waiting, hasLength(1));
      },
    );

    test(
      'an answer from the server is never turned into an offline sale',
      () async {
        final (c, pos, store) = await setup();
        fill(c);
        pos.error = const ApiException(
          message: 'Insufficient stock.',
          statusCode: 409,
        );

        await expectLater(
          c.read(offlineControllerProvider.notifier).checkout(
            c.read(cartControllerProvider),
            const [PaymentInput(method: PaymentMethod.cash, amount: 10000)],
          ),
          throwsA(isA<ApiException>()),
        );
        expect(await store.sales(), isEmpty);
      },
    );

    test(
      'a discount above the limit cannot be sold offline, a manager can',
      () async {
        final (c, pos, store) = await setup();
        fill(c, lineDiscount: const Discount.percent(20));
        pos.down = true;

        await expectLater(
          c.read(offlineControllerProvider.notifier).checkout(
            c.read(cartControllerProvider),
            const [PaymentInput(method: PaymentMethod.cash, amount: 8000)],
          ),
          throwsA(
            isA<OfflineSaleRefused>().having(
              (e) => e.reason,
              'reason',
              OfflineRefusal.needsApproval,
            ),
          ),
        );
        expect(await store.sales(), isEmpty);

        final (m, mpos, mstore) = await setup(canOverride: true);
        fill(m, lineDiscount: const Discount.percent(20));
        mpos.down = true;
        await m.read(offlineControllerProvider.notifier).checkout(
          m.read(cartControllerProvider),
          const [PaymentInput(method: PaymentMethod.cash, amount: 8000)],
        );
        expect(await mstore.sales(), hasLength(1));
      },
    );

    test('the 200-sale limit stops offline selling', () async {
      final (c, pos, store) = await setup();
      for (var i = 0; i < 200; i++) {
        await store.addSale(_sale('k$i', soldAt: DateTime.now()));
      }
      fill(c);
      pos.down = true;

      await expectLater(
        c.read(offlineControllerProvider.notifier).checkout(
          c.read(cartControllerProvider),
          const [PaymentInput(method: PaymentMethod.cash, amount: 10000)],
        ),
        throwsA(
          isA<OfflineSaleRefused>().having(
            (e) => e.limit,
            'limit',
            OfflineLimit.tooManySales,
          ),
        ),
      );
    });

    test(
      'syncing empties the queue once the server answers, and a refused sale can be retried or discarded',
      () async {
        var accept = true;
        final (c, pos, store) = await setup(
          script: _Script(
            (_) => accept
                ? _ok
                : (422, {'success': false, 'message': 'Refused', 'errors': {}}),
          ),
        );
        await store.addSale(_sale('a'));
        final notifier = c.read(offlineControllerProvider.notifier);

        accept = false;
        expect(await notifier.sync(), SyncOutcome.done);
        expect(c.read(offlineControllerProvider).failed, hasLength(1));
        expect(
          c.read(offlineControllerProvider).failed.single.error,
          'Refused',
        );

        accept = true;
        await notifier.retry('a');
        expect(c.read(offlineControllerProvider).sales, isEmpty);

        await store.addSale(_sale('b', status: PendingStatus.failed));
        await notifier.discard('b');
        expect(await store.sales(), isEmpty);
        pos.down = false;
      },
    );
  });
}

/// A POS repository whose checkout can fail like a dead network, or like a server answer.
class _FailingPos implements PosRepository {
  _FailingPos({this.canOverride = false});
  final bool canOverride;
  bool down = false;
  ApiException? error;

  @override
  Future<PosConfig> config() async => PosConfig(
    cashierMaxDiscountPercent: 10,
    canOverrideDiscount: canOverride,
  );

  @override
  Future<Order> checkout(Cart cart, List<PaymentInput> payments) async {
    if (down) {
      throw const ApiException(message: 'Cannot reach the server.');
    }
    if (error != null) throw error!;
    throw StateError('online checkout is not part of these tests');
  }

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

class VariantLookupFake {
  static VariantLookup hit() => VariantLookup.fromJson(_variant(1, 'COKE'));
}
