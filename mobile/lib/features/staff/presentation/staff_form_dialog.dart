import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../auth/presentation/auth_controller.dart';
import '../domain/staff.dart';
import 'staff_controller.dart';

/// New or existing staff member: account, roles, stores and (when editing) the active switch. A blank
/// password on edit keeps the current one; the server applies the same rules as the admin panel.
class StaffFormDialog extends ConsumerStatefulWidget {
  const StaffFormDialog({super.key, this.member});
  final StaffMember? member;

  @override
  ConsumerState<StaffFormDialog> createState() => _StaffFormDialogState();
}

class _StaffFormDialogState extends ConsumerState<StaffFormDialog> {
  late final _name = TextEditingController(text: widget.member?.name ?? '');
  late final _email = TextEditingController(text: widget.member?.email ?? '');
  final _password = TextEditingController();
  late final Set<String> _roles = {
    for (final r in widget.member?.roles ?? const <RoleOption>[]) r.name,
  };
  late final Set<int> _stores = {
    for (final s in widget.member?.stores ?? const <StoreOption>[]) s.id,
  };
  late bool _active = widget.member?.isActive ?? true;
  bool _busy = false;
  Map<String, String> _errors = const {};
  String? _generalError;

  bool get _editing => widget.member != null;

  @override
  void dispose() {
    _name.dispose();
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  bool get _valid =>
      _name.text.trim().isNotEmpty &&
      _email.text.trim().isNotEmpty &&
      _roles.isNotEmpty &&
      (_editing || _password.text.isNotEmpty);

  Future<void> _save() async {
    setState(() {
      _busy = true;
      _errors = const {};
      _generalError = null;
    });
    final input = StaffInput(
      name: _name.text,
      email: _email.text,
      password: _password.text,
      roles: _roles.toList()..sort(),
      storeIds: _stores.toList()..sort(),
      isActive: _editing ? _active : null,
    );
    try {
      final actions = ref.read(staffActionsProvider);
      final saved = _editing
          ? await actions.update(widget.member!.id, input)
          : await actions.create(input);
      if (mounted) Navigator.of(context).pop(saved);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _errors = {
          for (final entry in e.errors.entries)
            if (entry.value is List && (entry.value as List).isNotEmpty)
              entry.key: (entry.value as List).first.toString(),
        };
        _generalError = _errors.isEmpty ? e.message : null;
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final roles = ref.watch(staffRolesProvider).valueOrNull ?? const [];
    final stores = ref.watch(authControllerProvider).valueOrNull?.stores ?? [];
    return AlertDialog(
      title: Text(_editing ? 'Edit ${widget.member!.name}' : 'New user'),
      content: SizedBox(
        width: 440,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              TextField(
                key: const Key('staff-name'),
                controller: _name,
                decoration: InputDecoration(
                  labelText: 'Name',
                  errorText: _errors['name'],
                ),
                onChanged: (_) => setState(() {}),
              ),
              TextField(
                key: const Key('staff-email'),
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                decoration: InputDecoration(
                  labelText: 'Email (login)',
                  errorText: _errors['email'],
                ),
                onChanged: (_) => setState(() {}),
              ),
              TextField(
                key: const Key('staff-password'),
                controller: _password,
                obscureText: true,
                decoration: InputDecoration(
                  labelText: _editing ? 'New password (optional)' : 'Password',
                  helperText: _editing
                      ? 'Leave blank to keep the current one. A new password signs the user out everywhere.'
                      : 'At least 8 characters',
                  errorText: _errors['password'],
                ),
                onChanged: (_) => setState(() {}),
              ),
              const SizedBox(height: 12),
              Text('Roles', style: Theme.of(context).textTheme.titleSmall),
              if (_errors['roles'] != null)
                Text(
                  _errors['roles']!,
                  key: const Key('staff-roles-error'),
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              Wrap(
                spacing: 8,
                children: [
                  for (final r in roles)
                    FilterChip(
                      key: ValueKey('staff-role-${r.name}'),
                      label: Text(r.label),
                      selected: _roles.contains(r.name),
                      onSelected: (on) => setState(
                        () => on ? _roles.add(r.name) : _roles.remove(r.name),
                      ),
                    ),
                ],
              ),
              const SizedBox(height: 12),
              Text('Stores', style: Theme.of(context).textTheme.titleSmall),
              Text(
                'Owners reach every store automatically.',
                style: Theme.of(context).textTheme.bodySmall,
              ),
              if (_errors['store_ids'] != null)
                Text(
                  _errors['store_ids']!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              Wrap(
                spacing: 8,
                children: [
                  for (final s in stores)
                    FilterChip(
                      key: ValueKey('staff-store-${s.id}'),
                      label: Text(s.name),
                      selected: _stores.contains(s.id),
                      onSelected: (on) => setState(
                        () => on ? _stores.add(s.id) : _stores.remove(s.id),
                      ),
                    ),
                ],
              ),
              if (_editing)
                SwitchListTile(
                  key: const Key('staff-active'),
                  contentPadding: EdgeInsets.zero,
                  title: const Text('Active'),
                  subtitle: const Text(
                    'Inactive users cannot sign in and are signed out everywhere.',
                  ),
                  value: _active,
                  onChanged: (v) => setState(() => _active = v),
                ),
              if (_errors['is_active'] != null)
                Text(
                  _errors['is_active']!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              if (_generalError != null)
                Text(
                  _generalError!,
                  key: const Key('staff-error'),
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: _busy ? null : () => Navigator.of(context).pop(),
          child: const Text('Cancel'),
        ),
        FilledButton(
          key: const Key('staff-save'),
          onPressed: _busy || !_valid ? null : _save,
          child: const Text('Save'),
        ),
      ],
    );
  }
}
