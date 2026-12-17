import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/dio_client.dart';
import '../../../core/network/paged_list.dart';
import '../../../core/network/paginated.dart';
import '../../auth/presentation/auth_controller.dart';
import '../data/cash_repository_impl.dart';
import '../domain/cash_shift.dart';

final cashRepositoryProvider = Provider<CashRepository>(
  (ref) => CashRepositoryImpl(ref.watch(dioProvider)),
);

/// The store whose drawer is shown (defaults to the user's first store).
final cashStoreProvider = StateProvider<int?>((ref) {
  final stores = ref.watch(authControllerProvider).valueOrNull?.stores ?? [];
  return stores.isEmpty ? null : stores.first.id;
});

/// The open shift of a store with its live figures; null = the drawer is closed.
final currentShiftProvider = FutureProvider.autoDispose.family<CashShift?, int>(
  (ref, storeId) => ref.watch(cashRepositoryProvider).current(storeId),
);

typedef ShiftKey = ({int storeId, int id});

final shiftDetailProvider = FutureProvider.autoDispose
    .family<CashShift, ShiftKey>(
      (ref, key) =>
          ref.watch(cashRepositoryProvider).shift(key.storeId, key.id),
    );

/// Closed shifts, newest first (cash.view).
final shiftHistoryProvider = AsyncNotifierProvider.autoDispose
    .family<ShiftHistoryNotifier, PagedList<CashShift>, int>(
      ShiftHistoryNotifier.new,
    );

class ShiftHistoryNotifier
    extends AutoDisposeFamilyAsyncNotifier<PagedList<CashShift>, int>
    with PagedLoading<CashShift> {
  @override
  Future<PagedList<CashShift>> build(int arg) => loadFirstPage();

  @override
  Future<Paginated<CashShift>> fetchPage(int page) =>
      ref.read(cashRepositoryProvider).history(arg, page: page);
}

/// Mutations; the current shift and the history reload afterwards.
final cashActionsProvider = Provider<CashActions>(CashActions.new);

class CashActions {
  CashActions(this._ref);
  final Ref _ref;

  CashRepository get _repo => _ref.read(cashRepositoryProvider);

  Future<CashShift> open(int storeId, int openingFloat, {String? note}) =>
      _after(_repo.open(storeId, openingFloat, note: note));

  Future<CashShift> movement(
    int storeId,
    int shiftId, {
    required CashMovementType type,
    required int amount,
    required String reason,
  }) => _after(
    _repo.movement(
      storeId,
      shiftId,
      type: type,
      amount: amount,
      reason: reason,
    ),
  );

  Future<CashShift> close(
    int storeId,
    int shiftId, {
    required int countedCash,
    String? note,
  }) => _after(
    _repo.close(storeId, shiftId, countedCash: countedCash, note: note),
  );

  Future<CashShift> _after(Future<CashShift> op) async {
    final shift = await op;
    _ref.invalidate(currentShiftProvider);
    _ref.invalidate(shiftHistoryProvider);
    _ref.invalidate(shiftDetailProvider);
    return shift;
  }
}
