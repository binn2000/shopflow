import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/network/api_exception.dart';
import 'package:mobile/core/network/api_response.dart';

void main() {
  test('unwrapData returns data from success envelope', () {
    final data = unwrapData<Map<String, dynamic>>({
      'success': true,
      'message': 'Success',
      'data': {'status': 'ok'},
    });
    expect(data['status'], 'ok');
  });

  test('unwrapData throws ApiException with validation errors', () {
    expect(
      () => unwrapData<dynamic>({
        'success': false,
        'message': 'The given data was invalid.',
        'errors': {
          'email': ['required'],
        },
      }, statusCode: 422),
      throwsA(
        isA<ApiException>()
            .having((e) => e.isValidation, 'isValidation', true)
            .having((e) => e.errors['email'], 'errors.email', ['required']),
      ),
    );
  });

  test('non-envelope body maps to generic ApiException', () {
    final e = ApiException.fromResponseBody('<html>', 500);
    expect(e.message, 'Something went wrong');
    expect(e.statusCode, 500);
  });
}
