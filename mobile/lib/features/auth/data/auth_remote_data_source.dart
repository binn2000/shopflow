import 'package:dio/dio.dart';

import '../../../core/network/api_request.dart';

class LoginResult {
  const LoginResult({required this.token, required this.user});
  final String token;
  final Map<String, dynamic> user;
}

class AuthRemoteDataSource {
  const AuthRemoteDataSource(this._dio);
  final Dio _dio;

  Future<LoginResult> login(String email, String password) async {
    final data = await _call(
      () => _dio.post<dynamic>(
        '/auth/login',
        data: {'email': email, 'password': password, 'device_name': 'mobile'},
      ),
    );
    return LoginResult(
      token: data['token'] as String,
      user: data['user'] as Map<String, dynamic>,
    );
  }

  Future<Map<String, dynamic>> me() async {
    final data = await _call(() => _dio.get<dynamic>('/auth/me'));
    return data['user'] as Map<String, dynamic>;
  }

  Future<void> logout() async {
    await _call(() => _dio.post<dynamic>('/auth/logout'));
  }

  Future<Map<String, dynamic>> _call(
    Future<Response<dynamic>> Function() request,
  ) => apiRequest<Map<String, dynamic>>(request);
}
