import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/storage/token_storage.dart';
import 'package:mobile/features/auth/domain/auth_repository.dart';
import 'package:mobile/features/auth/domain/user.dart';

class FakeTokenStorage implements TokenStorage {
  FakeTokenStorage([this.token]);
  String? token;

  @override
  Future<String?> read() async => token;
  @override
  Future<void> write(String t) async => token = t;
  @override
  Future<void> clear() async => token = null;
}

const testUser = User(id: 1, name: 'Dev Admin', email: 'admin@shopflow.test');

class FakeAuthRepository implements AuthRepository {
  FakeAuthRepository({this.restored});
  User? restored;
  int logoutCalls = 0;

  @override
  Future<User> login(String email, String password) async {
    if (password != 'password') {
      throw const ApiException(message: 'Unauthenticated.', statusCode: 401);
    }
    return testUser;
  }

  @override
  Future<User?> restoreSession() async => restored;

  @override
  Future<void> logout() async => logoutCalls++;
}
