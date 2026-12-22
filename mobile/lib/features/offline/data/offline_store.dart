import 'package:sembast/sembast.dart';

import '../../customers/domain/customer.dart';
import '../../products/domain/product_variant.dart';
import '../domain/pending_sale.dart';

/// The till's local storage (ADR-035): a copy of the sellable catalog, the queue of sales waiting to sync, and a few
/// settings. Sembast keeps it in a file on mobile and in IndexedDB on the web.
abstract class OfflineStore {
  Future<void> replaceCatalog(List<Map<String, dynamic>> variants);
  Future<int> catalogSize();

  /// Barcode first, then SKU (case-insensitive) — same order as the server's lookup.
  Future<VariantLookup?> findByCode(String code);

  /// The customers the till may pick while offline: name, code and phone only.
  Future<void> replaceCustomers(List<Map<String, dynamic>> customers);

  /// Name, code or phone containing [query] (any case); an empty query lists the first ones by name.
  Future<List<Customer>> searchCustomers(String query, {int limit = 20});
  Future<void> clearCustomers();

  Future<void> addSale(PendingSale sale);
  Future<void> updateSale(PendingSale sale);
  Future<void> removeSale(String saleKey);
  Future<List<PendingSale>> sales();

  Future<void> putSetting(String key, Map<String, dynamic> value);
  Future<Map<String, dynamic>?> setting(String key);
}

class SembastOfflineStore implements OfflineStore {
  SembastOfflineStore(this._db);
  final Database _db;

  final _catalog = intMapStoreFactory.store('catalog');
  final _customers = intMapStoreFactory.store('customers');
  final _queue = stringMapStoreFactory.store('pending_sales');
  final _settings = stringMapStoreFactory.store('settings');

  @override
  Future<void> replaceCatalog(
    List<Map<String, dynamic>> variants,
  ) => _db.transaction((txn) async {
    await _catalog.delete(txn);
    for (final v in variants) {
      await _catalog.record(v['id'] as int).put(txn, {
        ...v,
        // Sembast filters are case-sensitive: keep a lower-case copy to match SKUs the way the server does.
        '_sku_lower': (v['sku'] as String).toLowerCase(),
      });
    }
  });

  @override
  Future<int> catalogSize() => _catalog.count(_db);

  @override
  Future<VariantLookup?> findByCode(String code) async {
    final c = code.trim();
    if (c.isEmpty) return null;
    final byBarcode = await _catalog.findFirst(
      _db,
      finder: Finder(filter: Filter.equals('barcode', c)),
    );
    final hit =
        byBarcode ??
        await _catalog.findFirst(
          _db,
          finder: Finder(filter: Filter.equals('_sku_lower', c.toLowerCase())),
        );
    return hit == null ? null : VariantLookup.fromJson(hit.value);
  }

  @override
  Future<void> replaceCustomers(List<Map<String, dynamic>> customers) =>
      _db.transaction((txn) async {
        await _customers.delete(txn);
        for (final c in customers) {
          await _customers.record(c['id'] as int).put(txn, {
            'id': c['id'],
            'code': c['code'],
            'name': c['name'],
            'phone': c['phone'],
          });
        }
      });

  @override
  Future<List<Customer>> searchCustomers(String query, {int limit = 20}) async {
    final q = query.trim().toLowerCase();
    final rows = await _customers.find(_db);
    final hits = [
      for (final r in rows)
        if (q.isEmpty ||
            ['name', 'code', 'phone'].any(
              (f) => (r.value[f] as String? ?? '').toLowerCase().contains(q),
            ))
          Customer.fromJson(r.value),
    ]..sort((a, b) => a.name.toLowerCase().compareTo(b.name.toLowerCase()));
    return hits.take(limit).toList();
  }

  @override
  Future<void> clearCustomers() => _customers.delete(_db);

  @override
  Future<void> addSale(PendingSale sale) =>
      _queue.record(sale.saleKey).put(_db, sale.toJson());

  @override
  Future<void> updateSale(PendingSale sale) => addSale(sale);

  @override
  Future<void> removeSale(String saleKey) => _queue.record(saleKey).delete(_db);

  @override
  Future<List<PendingSale>> sales() async {
    final rows = await _queue.find(_db);
    final sales = [for (final r in rows) PendingSale.fromJson(r.value)]
      ..sort((a, b) => a.soldAt.compareTo(b.soldAt));
    return sales;
  }

  @override
  Future<void> putSetting(String key, Map<String, dynamic> value) =>
      _settings.record(key).put(_db, value);

  @override
  Future<Map<String, dynamic>?> setting(String key) async {
    final v = await _settings.record(key).get(_db);
    return v == null ? null : Map<String, dynamic>.from(v);
  }
}
