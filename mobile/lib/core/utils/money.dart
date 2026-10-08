/// Money is integer VND end-to-end (ADR-013). No doubles, no decimals.
library;

/// THE rounding rule (ADR-019, same as App\Support\Money::roundHalfUp):
/// numerator / denominator rounded half up to a whole VND, integers only.
int roundHalfUp(int numerator, int denominator) {
  if (numerator < 0 || denominator <= 0) {
    throw ArgumentError(
      'roundHalfUp expects numerator >= 0 and denominator > 0',
    );
  }
  return (2 * numerator + denominator) ~/ (2 * denominator);
}

/// 1234567 → "1.234.567 ₫"
String formatVnd(int amount) {
  final negative = amount < 0;
  final digits = amount.abs().toString();
  final buf = StringBuffer();
  for (var i = 0; i < digits.length; i++) {
    if (i > 0 && (digits.length - i) % 3 == 0) buf.write('.');
    buf.write(digits[i]);
  }
  return '${negative ? '-' : ''}$buf ₫';
}

/// Lenient input parser: "12.000", "12,000 ₫", "12000" → 12000. Empty/invalid → null.
int? parseVnd(String input) {
  final digits = input.replaceAll(RegExp(r'[^0-9]'), '');
  if (digits.isEmpty) return null;
  return int.tryParse(digits);
}
