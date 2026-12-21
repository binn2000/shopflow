import '../../../l10n/app_localizations.dart';

import '../../../core/network/paginated.dart';

/// A member of the company's staff as the admin screens show them (ADR-030).
class StaffMember {
  const StaffMember({
    required this.id,
    required this.name,
    required this.email,
    required this.isActive,
    required this.roles,
    required this.stores,
    this.accessAll = false,
  });

  final int id;
  final String name;
  final String email;
  final bool isActive;
  final List<RoleOption> roles;
  final List<StoreOption> stores;

  /// Owners reach every store regardless of the assignment.
  final bool accessAll;

  factory StaffMember.fromJson(Map<String, dynamic> j) => StaffMember(
    id: j['id'] as int,
    name: j['name'] as String,
    email: j['email'] as String,
    isActive: j['is_active'] as bool? ?? true,
    roles: [
      for (final r in (j['roles'] as List<dynamic>? ?? const []))
        RoleOption.fromJson(r as Map<String, dynamic>),
    ],
    stores: [
      for (final s in (j['stores'] as List<dynamic>? ?? const []))
        StoreOption.fromJson(s as Map<String, dynamic>),
    ],
    accessAll: j['access_all'] as bool? ?? false,
  );
}

class RoleOption {
  const RoleOption({required this.name, required this.label});
  final String name;
  final String label;

  /// The role name in the active language; unknown roles keep the server's label.
  String localized(AppLocalizations l) => switch (name) {
    'super_admin' => l.roleSuperAdmin,
    'owner' => l.roleOwner,
    'manager' => l.roleManager,
    'cashier' => l.roleCashier,
    'warehouse' => l.roleWarehouse,
    _ => label,
  };

  factory RoleOption.fromJson(Map<String, dynamic> j) =>
      RoleOption(name: j['name'] as String, label: j['label'] as String);
}

class StoreOption {
  const StoreOption({required this.id, required this.name, this.code});
  final int id;
  final String name;
  final String? code;

  factory StoreOption.fromJson(Map<String, dynamic> j) => StoreOption(
    id: j['id'] as int,
    name: j['name'] as String,
    code: j['code'] as String?,
  );
}

/// What the user form submits. A blank [password] on edit keeps the current one.
class StaffInput {
  const StaffInput({
    required this.name,
    required this.email,
    required this.roles,
    required this.storeIds,
    this.password,
    this.isActive,
  });

  final String name;
  final String email;
  final String? password;
  final List<String> roles;
  final List<int> storeIds;
  final bool? isActive;

  Map<String, dynamic> toJson() => {
    'name': name.trim(),
    'email': email.trim(),
    if (password != null && password!.isNotEmpty) 'password': password,
    'roles': roles,
    'store_ids': storeIds,
    'is_active': ?isActive,
  };
}

abstract class StaffRepository {
  Future<Paginated<StaffMember>> list({String? query, String? role, int page});
  Future<List<RoleOption>> roles();
  Future<StaffMember> create(StaffInput input);
  Future<StaffMember> update(int id, StaffInput input);
  Future<void> delete(int id);
}
