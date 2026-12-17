import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../auth/domain/user.dart';
import '../../auth/presentation/auth_controller.dart';
import 'profile_controller.dart';

/// The signed-in user's own account (ADR-030): who they are, what they may do, edit name/email, change the
/// password and sign out. Roles and stores are shown, not editable (an administrator does that).
class ProfilePage extends ConsumerWidget {
  const ProfilePage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).valueOrNull;
    if (user == null) return const Scaffold(body: SizedBox.shrink());

    return Scaffold(
      appBar: AppBar(title: const Text('My account')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    user.name,
                    key: const Key('profile-name'),
                    style: Theme.of(context).textTheme.titleLarge,
                  ),
                  Text(user.email, key: const Key('profile-email')),
                  const SizedBox(height: 12),
                  Text(
                    'Roles: ${user.roles.isEmpty ? '—' : user.roles.join(', ')}',
                  ),
                  Text(
                    'Stores: ${user.stores.isEmpty ? '—' : user.stores.map((s) => s.name).join(', ')}',
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 8),
          ListTile(
            key: const Key('profile-edit'),
            leading: const Icon(Icons.edit_outlined),
            title: const Text('Edit name or email'),
            onTap: () => showDialog<void>(
              context: context,
              builder: (_) => _EditProfileDialog(user: user),
            ),
          ),
          ListTile(
            key: const Key('profile-password'),
            leading: const Icon(Icons.lock_outline),
            title: const Text('Change password'),
            subtitle: const Text('Your other devices will be signed out'),
            onTap: () => showDialog<void>(
              context: context,
              builder: (_) => const _ChangePasswordDialog(),
            ),
          ),
          ListTile(
            key: const Key('profile-logout'),
            leading: const Icon(Icons.logout),
            title: const Text('Sign out'),
            onTap: () => ref.read(authControllerProvider.notifier).logout(),
          ),
        ],
      ),
    );
  }
}

String _firstError(ApiException e) =>
    e.errors.values
        .whereType<List<dynamic>>()
        .expand((v) => v)
        .firstOrNull
        ?.toString() ??
    e.message;

class _EditProfileDialog extends ConsumerStatefulWidget {
  const _EditProfileDialog({required this.user});
  final User user;

  @override
  ConsumerState<_EditProfileDialog> createState() => _EditProfileDialogState();
}

class _EditProfileDialogState extends ConsumerState<_EditProfileDialog> {
  late final _name = TextEditingController(text: widget.user.name);
  late final _email = TextEditingController(text: widget.user.email);
  final _current = TextEditingController();
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _name.dispose();
    _email.dispose();
    _current.dispose();
    super.dispose();
  }

  bool get _emailChanged => _email.text.trim() != widget.user.email;

  bool get _valid =>
      _name.text.trim().isNotEmpty &&
      _email.text.trim().isNotEmpty &&
      (!_emailChanged || _current.text.isNotEmpty);

  Future<void> _save() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final updated = await ref
          .read(profileRepositoryProvider)
          .update(
            name: _name.text.trim(),
            email: _emailChanged ? _email.text.trim() : null,
            currentPassword: _emailChanged ? _current.text : null,
          );
      ref.read(authControllerProvider.notifier).updateUser(updated);
      if (mounted) Navigator.of(context).pop();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = _firstError(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: const Text('Edit account'),
    content: SingleChildScrollView(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          TextField(
            key: const Key('profile-name-field'),
            controller: _name,
            decoration: const InputDecoration(labelText: 'Name'),
            onChanged: (_) => setState(() {}),
          ),
          TextField(
            key: const Key('profile-email-field'),
            controller: _email,
            keyboardType: TextInputType.emailAddress,
            decoration: const InputDecoration(labelText: 'Email (login)'),
            onChanged: (_) => setState(() {}),
          ),
          if (_emailChanged)
            TextField(
              key: const Key('profile-current-field'),
              controller: _current,
              obscureText: true,
              decoration: const InputDecoration(
                labelText: 'Current password',
                helperText: 'Needed to change your login email',
              ),
              onChanged: (_) => setState(() {}),
            ),
          if (_error != null)
            Text(
              _error!,
              key: const Key('profile-error'),
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
        ],
      ),
    ),
    actions: [
      TextButton(
        onPressed: _busy ? null : () => Navigator.of(context).pop(),
        child: const Text('Cancel'),
      ),
      FilledButton(
        key: const Key('profile-save'),
        onPressed: _busy || !_valid ? null : _save,
        child: const Text('Save'),
      ),
    ],
  );
}

class _ChangePasswordDialog extends ConsumerStatefulWidget {
  const _ChangePasswordDialog();

  @override
  ConsumerState<_ChangePasswordDialog> createState() =>
      _ChangePasswordDialogState();
}

class _ChangePasswordDialogState extends ConsumerState<_ChangePasswordDialog> {
  final _current = TextEditingController();
  final _next = TextEditingController();
  final _confirm = TextEditingController();
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _current.dispose();
    _next.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (_next.text.length < 8) {
      setState(() => _error = 'The new password needs at least 8 characters.');
      return;
    }
    if (_next.text != _confirm.text) {
      setState(() => _error = 'The two new passwords do not match.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref
          .read(profileRepositoryProvider)
          .changePassword(
            current: _current.text,
            password: _next.text,
            confirmation: _confirm.text,
          );
      if (!mounted) return;
      Navigator.of(context).pop();
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(const SnackBar(content: Text('Password changed')));
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = _firstError(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: const Text('Change password'),
    content: SingleChildScrollView(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          TextField(
            key: const Key('password-current'),
            controller: _current,
            obscureText: true,
            decoration: const InputDecoration(labelText: 'Current password'),
            onChanged: (_) => setState(() {}),
          ),
          TextField(
            key: const Key('password-new'),
            controller: _next,
            obscureText: true,
            decoration: const InputDecoration(labelText: 'New password'),
            onChanged: (_) => setState(() {}),
          ),
          TextField(
            key: const Key('password-confirm'),
            controller: _confirm,
            obscureText: true,
            decoration: const InputDecoration(labelText: 'Repeat new password'),
            onChanged: (_) => setState(() {}),
          ),
          if (_error != null)
            Text(
              _error!,
              key: const Key('password-error'),
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
        ],
      ),
    ),
    actions: [
      TextButton(
        onPressed: _busy ? null : () => Navigator.of(context).pop(),
        child: const Text('Cancel'),
      ),
      FilledButton(
        key: const Key('password-save'),
        onPressed: _busy || _current.text.isEmpty || _next.text.isEmpty
            ? null
            : _save,
        child: const Text('Change password'),
      ),
    ],
  );
}
