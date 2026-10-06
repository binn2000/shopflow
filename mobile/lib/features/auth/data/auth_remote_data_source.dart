import 'package:dio/dio.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/network/api_response.dart';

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
  ) async {
    try {
      final res = await request();
      return unwrapData<Map<String, dynamic>>(
        res.data,
        statusCode: res.statusCode,
      );
    } on DioException catch (e) {
      final err = e.error;
      if (err is ApiException && e.response != null) throw err;
      throw const ApiException(
        message: 'Cannot reach the server. Check your connection.',
      );
    }
  }
}
