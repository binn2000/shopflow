import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// The signed-in user as the server last described them, so a till that restarts without a connection can still
/// open and sell (ADR-035). Kept in secure storage next to the token and cleared with it. It only drives the
/// screens: the server checks every request again, including the sales queued meanwhile.
abstract class SessionCache {
  Future<Map<String, dynamic>?> read();
  Future<void> write(Map<String, dynamic> user);
  Future<void> clear();
}

/// Remembers nothing.
class NoSessionCache implements SessionCache {
  const NoSessionCache();

  @override
  Future<Map<String, dynamic>?> read() async => null;

  @override
  Future<void> write(Map<String, dynamic> user) async {}

  @override
  Future<void> clear() async {}
}

class SecureSessionCache implements SessionCache {
  const SecureSessionCache([this._storage = const FlutterSecureStorage()]);

  static const _key = 'session_user';
  final FlutterSecureStorage _storage;

  @override
  Future<Map<String, dynamic>?> read() async {
    final raw = await _storage.read(key: _key);
    return raw == null ? null : jsonDecode(raw) as Map<String, dynamic>;
  }

  @override
  Future<void> write(Map<String, dynamic> user) =>
      _storage.write(key: _key, value: jsonEncode(user));

  @override
  Future<void> clear() => _storage.delete(key: _key);
}
