import 'package:dio/dio.dart';

import 'api_exception.dart';
import 'api_response.dart';

/// Runs a Dio request and returns the envelope `data`.
/// Every failure surfaces as [ApiException] (server message, or a network message).
Future<T> apiRequest<T>(Future<Response<dynamic>> Function() request) async {
  try {
    final res = await request();
    return unwrapData<T>(res.data, statusCode: res.statusCode);
  } on DioException catch (e) {
    final err = e.error;
    if (err is ApiException && e.response != null) throw err;
    throw const ApiException(
      message: 'Cannot reach the server. Check your connection.',
    );
  }
}
