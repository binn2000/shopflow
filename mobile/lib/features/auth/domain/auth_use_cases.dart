import 'auth_repository.dart';
import 'user.dart';

class LoginUseCase {
  const LoginUseCase(this._repo);
  final AuthRepository _repo;

  Future<User> call(String email, String password) =>
      _repo.login(email.trim(), password);
}

class RestoreSessionUseCase {
  const RestoreSessionUseCase(this._repo);
  final AuthRepository _repo;

  Future<User?> call() => _repo.restoreSession();
}

class LogoutUseCase {
  const LogoutUseCase(this._repo);
  final AuthRepository _repo;

  Future<void> call() => _repo.logout();
}
