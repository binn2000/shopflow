class Supplier {
  const Supplier({
    required this.id,
    required this.name,
    this.code,
    this.contactName,
    this.phone,
    this.email,
    this.taxCode,
    this.address,
    this.note,
    this.isActive = true,
  });

  final int id;
  final String? code;
  final String name;
  final String? contactName;
  final String? phone;
  final String? email;
  final String? taxCode;
  final String? address;
  final String? note;
  final bool isActive;

  factory Supplier.fromJson(Map<String, dynamic> json) => Supplier(
    id: json['id'] as int,
    code: json['code'] as String?,
    name: json['name'] as String,
    contactName: json['contact_name'] as String?,
    phone: json['phone'] as String?,
    email: json['email'] as String?,
    taxCode: json['tax_code'] as String?,
    address: json['address'] as String?,
    note: json['note'] as String?,
    isActive: json['is_active'] as bool? ?? true,
  );
}

/// Create / update payload; blank fields are sent as null (clears them).
class SupplierInput {
  const SupplierInput({
    required this.name,
    this.contactName,
    this.phone,
    this.email,
    this.taxCode,
    this.address,
    this.note,
    this.isActive = true,
  });

  final String name;
  final String? contactName;
  final String? phone;
  final String? email;
  final String? taxCode;
  final String? address;
  final String? note;
  final bool isActive;

  static String? _blankToNull(String? v) =>
      (v == null || v.trim().isEmpty) ? null : v.trim();

  Map<String, dynamic> toJson() => {
    'name': name.trim(),
    'contact_name': _blankToNull(contactName),
    'phone': _blankToNull(phone), // server normalises (+84 → 0)
    'email': _blankToNull(email),
    'tax_code': _blankToNull(taxCode),
    'address': _blankToNull(address),
    'note': _blankToNull(note),
    'is_active': isActive,
  };
}
