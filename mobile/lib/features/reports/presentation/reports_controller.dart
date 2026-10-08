import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../../auth/presentation/auth_controller.dart';
import '../data/report_repository_impl.dart';
import '../domain/report_repository.dart';
import '../domain/reports.dart';

final reportRepositoryProvider = Provider<ReportRepository>(
  (ref) => ReportRepositoryImpl(ref.watch(dioProvider)),
);

/// The store the reports and dashboard show (defaults to the user's first store).
final reportStoreProvider = StateProvider<int?>((ref) {
  final stores = ref.watch(authControllerProvider).valueOrNull?.stores ?? [];
  return stores.isEmpty ? null : stores.first.id;
});

final dashboardProvider = FutureProvider.autoDispose.family<Dashboard, int>(
  (ref, storeId) => ref.watch(reportRepositoryProvider).dashboard(storeId),
);

typedef ReportKey = ({int storeId, DateTime from, DateTime to});

final salesReportProvider = FutureProvider.autoDispose
    .family<SalesReport, ReportKey>(
      (ref, key) => ref
          .watch(reportRepositoryProvider)
          .sales(key.storeId, from: key.from, to: key.to),
    );

final purchaseReportProvider = FutureProvider.autoDispose
    .family<PurchaseReport, ReportKey>(
      (ref, key) => ref
          .watch(reportRepositoryProvider)
          .purchases(key.storeId, from: key.from, to: key.to),
    );

final stockReportProvider = FutureProvider.autoDispose.family<StockReport, int>(
  (ref, storeId) => ref.watch(reportRepositoryProvider).stock(storeId),
);
