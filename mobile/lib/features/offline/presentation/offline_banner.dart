import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/l10n/locale_controller.dart';
import 'offline_controller.dart';

/// Shown while sales rung up offline are still on this device (ADR-035). On the web it also warns that clearing the
/// browser's data would lose them.
class OfflineBanner extends ConsumerWidget {
  const OfflineBanner({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final state = ref.watch(offlineControllerProvider);
    if (state.sales.isEmpty) return const SizedBox.shrink();
    final l10n = context.l10n;
    final failed = state.failed.length;
    final scheme = Theme.of(context).colorScheme;

    return Material(
      key: const Key('offline-banner'),
      color: failed > 0 ? scheme.errorContainer : scheme.tertiaryContainer,
      child: InkWell(
        onTap: () => context.push('/offline-sales'),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
          child: Row(
            children: [
              const Icon(Icons.cloud_off_outlined, size: 20),
              const SizedBox(width: 8),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (state.waiting.isNotEmpty)
                      Text(l10n.offlineBannerWaiting(state.waiting.length)),
                    if (failed > 0) Text(l10n.offlineBannerFailed(failed)),
                    if (kIsWeb)
                      Text(
                        l10n.offlineWebWarning,
                        style: Theme.of(context).textTheme.bodySmall,
                      ),
                  ],
                ),
              ),
              if (state.waiting.isNotEmpty)
                TextButton(
                  key: const Key('offline-sync-now'),
                  onPressed: state.syncing
                      ? null
                      : () =>
                            ref.read(offlineControllerProvider.notifier).sync(),
                  child: Text(
                    state.syncing ? l10n.offlineSyncing : l10n.offlineSyncNow,
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
