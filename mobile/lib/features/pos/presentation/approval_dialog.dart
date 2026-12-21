import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../domain/cart.dart';
import 'cart_controller.dart';
import '../../../core/l10n/locale_controller.dart';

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
      title: Text(context.l10n.approvalTitle),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(context.l10n.approvalExplain),
          TextField(
            key: const Key('approval-email'),
            controller: _email,
            keyboardType: TextInputType.emailAddress,
            decoration: InputDecoration(
              labelText: context.l10n.approvalManagerEmail,
            ),
          ),
          TextField(
            key: const Key('approval-password'),
            controller: _password,
            obscureText: true,
            decoration: InputDecoration(labelText: context.l10n.commonPassword),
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
          child: Text(context.l10n.commonCancel),
        ),
        FilledButton(
          onPressed: _busy ? null : _submit,
          child: Text(context.l10n.posApprove),
        ),
      ],
    );
  }
}
