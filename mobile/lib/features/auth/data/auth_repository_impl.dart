import '../../../core/network/api_exception.dart';
import '../../../core/storage/token_storage.dart';
import '../domain/auth_repository.dart';
import '../domain/user.dart';
import 'auth_remote_data_source.dart';

class AuthRepositoryImpl implements AuthRepository {
  const AuthRepositoryImpl(this._remote, this._storage);

  final AuthRemoteDataSource _remote;
  final TokenStorage _storage;

  @override
  Future<User> login(String email, String password) async {
    final result = await _remote.login(email, password);
    await _storage.write(result.token);
    return User.fromJson(result.user);
  }

  @override
  Future<User?> restoreSession() async {
    if (await _storage.read() == null) return null;
    try {
      return User.fromJson(await _remote.me());
    } on ApiException catch (e) {
      if (e.isUnauthenticated) {
        await _storage.clear();
        return null;
      }
      rethrow;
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
    }
  }
}
