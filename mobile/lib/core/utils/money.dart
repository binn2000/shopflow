/// Money is integer VND end-to-end (ADR-013). No doubles, no decimals.
library;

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
