class UserStore {
  const UserStore({required this.id, required this.name, required this.code});

  final int id;
  final String name;
  final String code;

  factory UserStore.fromJson(Map<String, dynamic> json) => UserStore(
    id: json['id'] as int,
    name: json['name'] as String,
    code: json['code'] as String,
  );
}

class User {
  const User({
    required this.id,
    required this.name,
    required this.email,
    this.companyId,
    this.roles = const [],
    this.permissions = const {},
    this.stores = const [],
  });

  final int id;
  final String name;
  final String email;
  final int? companyId;
  final List<String> roles;
  final Set<String> permissions;
  final List<UserStore> stores;

  /// UI hint only (show/hide actions). The backend re-checks every request.
  bool can(String permission) => permissions.contains(permission);

  factory User.fromJson(Map<String, dynamic> json) => User(
    id: json['id'] as int,
    name: json['name'] as String,
    email: json['email'] as String,
    companyId: json['company_id'] as int?,
    roles: _strings(json['roles']).toList(),
    permissions: _strings(json['permissions']).toSet(),
    stores: (json['stores'] as List<dynamic>? ?? const [])
        .map((s) => UserStore.fromJson(s as Map<String, dynamic>))
        .toList(),
  );

  static Iterable<String> _strings(Object? value) =>
      (value as List<dynamic>? ?? const []).cast<String>();
}
