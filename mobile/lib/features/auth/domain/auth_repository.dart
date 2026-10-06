import 'user.dart';

abstract class AuthRepository {
  /// Logs in and persists the token. Throws ApiException on failure.
  Future<User> login(String email, String password);

  /// Returns the current user, or null when there is no stored token.
  Future<User?> restoreSession();

  /// Revokes the token server-side (best effort) and clears it locally.
  Future<void> logout();
}
