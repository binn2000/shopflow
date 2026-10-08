import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../domain/cart.dart';
import 'cart_controller.dart';

/// A Manager/Owner enters their credentials on this device to approve
/// discounts above the cashier limit for the current sale (ADR-019).
class ApprovalDialog extends ConsumerStatefulWidget {
  const ApprovalDialog({super.key});

  @override
  ConsumerState<ApprovalDialog> createState() => _ApprovalDialogState();
}

class _ApprovalDialogState extends ConsumerState<ApprovalDialog> {
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final grant = await ref
          .read(posRepositoryProvider)
          .approveDiscount(
            _email.text,
            _password.text,
            ref.read(cartControllerProvider),
          );
      ref.read(cartControllerProvider.notifier).attachApproval(grant);
      if (mounted) Navigator.of(context).pop<DiscountApprovalGrant>(grant);
    } on ApiException catch (e) {
      final first = e.errors.values
          .whereType<List<dynamic>>()
          .expand((v) => v)
          .firstOrNull;
      if (mounted) setState(() => _error = first?.toString() ?? e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Manager approval'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Text(
            'A manager approves the discounts of this sale as it is now. '
            'Changing the cart afterwards needs a new approval.',
          ),
          TextField(
            key: const Key('approval-email'),
            controller: _email,
            keyboardType: TextInputType.emailAddress,
            decoration: const InputDecoration(labelText: 'Manager email'),
          ),
          TextField(
            key: const Key('approval-password'),
            controller: _password,
            obscureText: true,
            decoration: const InputDecoration(labelText: 'Password'),
            onSubmitted: (_) => _submit(),
          ),
          if (_error != null)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Text(
                _error!,
                style: TextStyle(color: Theme.of(context).colorScheme.error),
              ),
            ),
        ],
      ),
      actions: [
        TextButton(
          onPressed: _busy ? null : () => Navigator.of(context).pop(),
          child: const Text('Cancel'),
        ),
        FilledButton(
          onPressed: _busy ? null : _submit,
          child: const Text('Approve'),
        ),
      ],
    );
  }
}
