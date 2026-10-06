/// Error mapped from the Laravel error envelope
/// `{"success": false, "message": "...", "errors": {...}}`.
class ApiException implements Exception {
  const ApiException({
    required this.message,
    this.statusCode,
    this.errors = const {},
  });

  final String message;
  final int? statusCode;
  final Map<String, dynamic> errors;

  bool get isUnauthenticated => statusCode == 401;
  bool get isValidation => statusCode == 422;

  factory ApiException.fromResponseBody(Object? body, int? statusCode) {
    if (body is Map<String, dynamic>) {
      final errors = body['errors'];
      return ApiException(
        message: (body['message'] as String?) ?? 'Something went wrong',
        statusCode: statusCode,
        errors: errors is Map<String, dynamic> ? errors : const {},
      );
    }
    return ApiException(
      message: 'Something went wrong',
      statusCode: statusCode,
    );
  }

  @override
  String toString() => 'ApiException($statusCode): $message';
}
