import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';
import '../../auth/domain/user.dart';

/// The signed-in user's own account: name, email and password (ADR-030).
class ProfileRepository {
  const ProfileRepository(this._dio);
  final Dio _dio;

  /// Changing the email (the login) needs [currentPassword].
  Future<User> update({
    String? name,
    String? email,
    String? currentPassword,
  }) async {
    final data = await apiRequest<Map<String, dynamic>>(
      () => _dio.patch<dynamic>(
        '/profile',
        data: {
          'name': ?name,
          'email': ?email,
          'current_password': ?currentPassword,
        },
      ),
    );
    return User.fromJson(data['user'] as Map<String, dynamic>);
  }

  /// Other devices are signed out; this one stays signed in.
  Future<void> changePassword({
    required String current,
    required String password,
    required String confirmation,
  }) async {
    await apiRequest<dynamic>(
      () => _dio.post<dynamic>(
        '/profile/password',
        data: {
          'current_password': current,
          'password': password,
          'password_confirmation': confirmation,
        },
      ),
    );
  }
}
