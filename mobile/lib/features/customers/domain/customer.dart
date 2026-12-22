class Customer {
  const Customer({
    required this.id,
    required this.name,
    this.code,
    this.phone,
    this.email,
    this.address,
    this.note,
    this.isActive = true,
  });

  /// Typed in at the till without a connection: not on the server yet (ADR-035).
  const Customer.pending({required this.name, required this.phone})
    : id = 0,
      code = null,
      email = null,
      address = null,
      note = null,
      isActive = true;

  bool get isPending => id == 0;

  /// Same rule as the server's: digits only, +84 → 0.
  static String normalizePhone(String input) {
    final digits = input.replaceAll(RegExp(r'\D'), '');
    return digits.startsWith('84') && digits.length >= 11
        ? '0${digits.substring(2)}'
        : digits;
  }

  static bool isValidPhone(String normalized) =>
      RegExp(r'^0\d{8,10}$').hasMatch(normalized);

  final int id;
  final String? code;
  final String name;
  final String? phone;
  final String? email;
  final String? address;
  final String? note;
  final bool isActive;

  factory Customer.fromJson(Map<String, dynamic> json) => Customer(
    id: json['id'] as int,
    code: json['code'] as String?,
    name: json['name'] as String,
    phone: json['phone'] as String?,
    email: json['email'] as String?,
    address: json['address'] as String?,
    note: json['note'] as String?,
    isActive: json['is_active'] as bool? ?? true,
  );
}

/// Create / update payload. The form always sends every field (blank → null clears it).
class CustomerInput {
  const CustomerInput({
    required this.name,
    this.phone,
    this.email,
    this.address,
    this.note,
    this.isActive = true,
  });

  final String name;
  final String? phone;
  final String? email;
  final String? address;
  final String? note;
  final bool isActive;

  static String? _blankToNull(String? v) =>
      (v == null || v.trim().isEmpty) ? null : v.trim();

  Map<String, dynamic> toJson() => {
    'name': name.trim(),
    'phone': _blankToNull(phone), // server normalises (+84 → 0, digits only)
    'email': _blankToNull(email),
    'address': _blankToNull(address),
    'note': _blankToNull(note),
    'is_active': isActive,
  };
}
