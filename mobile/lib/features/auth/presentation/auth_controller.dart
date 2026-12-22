import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/network/dio_client.dart';
import '../../../core/storage/session_cache.dart';
import '../../../core/storage/token_storage.dart';
import '../../offline/presentation/offline_providers.dart';
import '../data/auth_remote_data_source.dart';
import '../data/auth_repository_impl.dart';
import '../domain/auth_repository.dart';
import '../domain/auth_use_cases.dart';
import '../domain/user.dart';

final authRepositoryProvider = Provider<AuthRepository>(
  (ref) => AuthRepositoryImpl(
    AuthRemoteDataSource(ref.watch(dioProvider)),
    ref.watch(tokenStorageProvider),
    const SecureSessionCache(),
  ),
);

/// Current session: loading while restoring, data(null) = signed out.
final authControllerProvider = AsyncNotifierProvider<AuthController, User?>(
  AuthController.new,
);

class AuthController extends AsyncNotifier<User?> {
  AuthRepository get _repo => ref.read(authRepositoryProvider);

  @override
  Future<User?> build() async {
    // A 401 on an authenticated request means the session is gone.
    ref.listen<int>(sessionExpiredProvider, (_, _) async {
      await ref.read(tokenStorageProvider).clear();
      await const SecureSessionCache().clear();
      state = const AsyncData(null);
    });
    try {
      return await RestoreSessionUseCase(_repo)();
    } on ApiException {
      // Server unreachable etc.: show the login screen, keep the stored token.
      return null;
    }
  }

  /// Throws [ApiException] on failure so the login form can show the message.
  Future<void> login(String email, String password) async {
    final user = await LoginUseCase(_repo)(email, password);
    state = AsyncData(user);
  }

  /// The signed-in user changed their own details (profile screen): keep the session in sync.
  void updateUser(User user) => state = AsyncData(user);

  Future<void> logout() async {
    // Not awaited: signing out must never wait for (or fail on) local storage.
    unawaited(_forgetCustomers());
    await LogoutUseCase(_repo)();
    state = const AsyncData(null);
  }

  /// Customer names and phones kept for offline selling do not outlive the session.
  Future<void> _forgetCustomers() async {
    try {
      await (await ref.read(offlineStoreProvider.future)).clearCustomers();
    } on Object {
      // Local storage unavailable: nothing was kept.
    }
  }
}
