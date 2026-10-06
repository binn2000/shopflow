import 'api_exception.dart';

/// Unwraps the success envelope `{"success": true, "message": "...", "data": ...}`.
/// Throws [ApiException] if the body is not a successful envelope.
T unwrapData<T>(Object? body, {int? statusCode}) {
  if (body is Map<String, dynamic> && body['success'] == true) {
    return body['data'] as T;
  }
  throw ApiException.fromResponseBody(body, statusCode);
}
