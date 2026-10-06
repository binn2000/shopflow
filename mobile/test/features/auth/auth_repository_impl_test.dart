import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/features/auth/data/auth_remote_data_source.dart';
import 'package:mobile/features/auth/data/auth_repository_impl.dart';

import 'fakes.dart';

class _FakeRemote implements AuthRemoteDataSource {
  _FakeRemote({this.meError, this.logoutError});
  final ApiException? meError;
  final ApiException? logoutError;

  @override
  @override
  Future<LoginResult> login(String email, String password) async =>
      const LoginResult(
        token: 'tok-123',
        user: {'id': 1, 'name': 'Dev Admin', 'email': 'admin@shopflow.test'},
      );

  @override
  Future<Map<String, dynamic>> me() async {
    if (meError != null) throw meError!;
    return {'id': 1, 'name': 'Dev Admin', 'email': 'admin@shopflow.test'};
  }

  @override
  Future<void> logout() async {
    if (logoutError != null) throw logoutError!;
  }
}

void main() {
  test('login stores the token', () async {
    final storage = FakeTokenStorage();
    final repo = AuthRepositoryImpl(_FakeRemote(), storage);
    final user = await repo.login('a@b.c', 'pw');
    expect(user.email, 'admin@shopflow.test');
    expect(storage.token, 'tok-123');
  });

  test('restoreSession returns null without a stored token', () async {
    final repo = AuthRepositoryImpl(_FakeRemote(), FakeTokenStorage());
    expect(await repo.restoreSession(), isNull);
  });

  test('restoreSession clears an invalid token on 401', () async {
    final storage = FakeTokenStorage('stale');
    final repo = AuthRepositoryImpl(
      _FakeRemote(meError: const ApiException(message: 'x', statusCode: 401)),
      storage,
    );
    expect(await repo.restoreSession(), isNull);
    expect(storage.token, isNull);
  });

  test('restoreSession keeps the token on non-401 errors', () async {
    final storage = FakeTokenStorage('keep');
    final repo = AuthRepositoryImpl(
      _FakeRemote(meError: const ApiException(message: 'down')),
      storage,
    );
    await expectLater(repo.restoreSession(), throwsA(isA<ApiException>()));
    expect(storage.token, 'keep');
  });

  test('logout clears the token even if the API call fails', () async {
    final storage = FakeTokenStorage('tok');
    final repo = AuthRepositoryImpl(
      _FakeRemote(
        logoutError: const ApiException(message: 'x', statusCode: 401),
      ),
      storage,
    );
    await repo.logout();
    expect(storage.token, isNull);
  });
}
