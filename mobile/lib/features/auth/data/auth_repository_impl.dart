import '../../../core/network/api_exception.dart';
import '../../../core/storage/session_cache.dart';
import '../../../core/storage/token_storage.dart';
import '../domain/auth_repository.dart';
import '../domain/user.dart';
import 'auth_remote_data_source.dart';

class AuthRepositoryImpl implements AuthRepository {
  const AuthRepositoryImpl(
    this._remote,
    this._storage, [
    this._cache = const NoSessionCache(),
  ]);

  final AuthRemoteDataSource _remote;
  final TokenStorage _storage;
  final SessionCache _cache;

  @override
  Future<User> login(String email, String password) async {
    final result = await _remote.login(email, password);
    await _storage.write(result.token);
    await _cache.write(result.user);
    return User.fromJson(result.user);
  }

  @override
  Future<User?> restoreSession() async {
    if (await _storage.read() == null) return null;
    try {
      final user = await _remote.me();
      await _cache.write(user);
      return User.fromJson(user);
    } on ApiException catch (e) {
      if (e.isUnauthenticated) {
        await _storage.clear();
        await _cache.clear();
        return null;
      }
      // Unreachable (or failing) server: keep working as the user it last confirmed.
      final code = e.statusCode;
      final cached = code == null || code >= 500 ? await _cache.read() : null;
      if (cached == null) rethrow;
      return User.fromJson(cached);
    }
  }

  @override
  Future<void> logout() async {
    try {
      await _remote.logout();
    } on ApiException {
      // Token may already be invalid server-side; still clear it locally.
    } finally {
      await _storage.clear();
      await _cache.clear();
    }
  }
}
