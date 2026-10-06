import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/utils/money.dart';

void main() {
  test('formatVnd groups thousands with dots', () {
    expect(formatVnd(0), '0 ₫');
    expect(formatVnd(999), '999 ₫');
    expect(formatVnd(12000), '12.000 ₫');
    expect(formatVnd(1234567), '1.234.567 ₫');
    expect(formatVnd(-5000), '-5.000 ₫');
  });

  test('parseVnd accepts formatted input and rejects empty', () {
    expect(parseVnd('12.000'), 12000);
    expect(parseVnd('12,000 ₫'), 12000);
    expect(parseVnd('0'), 0);
    expect(parseVnd(''), isNull);
    expect(parseVnd('abc'), isNull);
  });
}
