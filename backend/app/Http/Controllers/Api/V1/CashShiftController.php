<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Cash\CloseCashShift;
use App\Actions\Cash\OpenCashShift;
use App\Actions\Cash\RecordCashMovement;
use App\Enums\CashMovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cash\CashMovementRequest;
use App\Http\Requests\Cash\CloseCashShiftRequest;
use App\Http\Requests\Cash\OpenCashShiftRequest;
use App\Http\Resources\CashShiftDetailResource;
use App\Http\Resources\CashShiftResource;
use App\Models\CashShift;
use App\Models\Store;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * /stores/{store}/cash-shifts (behind store.access), ADR-031. Opening, closing and paying cash in or out need
 * cash.manage; the history of every shift (also other people's) needs cash.view. Whoever works the drawer may
 * look at the current shift.
 */
class CashShiftController extends Controller
{
    public function index(Request $request, Store $store): JsonResponse
    {
        Gate::authorize('cash.view');
        $request->validate([
            'status' => ['sometimes', 'in:open,closed'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $shifts = CashShift::query()
            ->where('store_id', $store->id)
            ->when($request->string('status')->toString() === 'open', fn ($b) => $b->whereNull('closed_at'))
            ->when($request->string('status')->toString() === 'closed', fn ($b) => $b->whereNotNull('closed_at'))
            ->with(['store:id,name', 'opener:id,name', 'closer:id,name'])
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($shifts, CashShiftResource::class);
    }

    /** The open shift of the store with its live figures, or null when the drawer is closed. */
    public function current(Request $request, Store $store): JsonResponse
    {
        $this->authorizeAny($request);
        $shift = CashShift::query()->where('store_id', $store->id)->whereNull('closed_at')->first();

        return ApiResponse::success($shift === null ? null : $this->detail($request, $shift));
    }

    public function show(Request $request, Store $store, CashShift $shift): JsonResponse
    {
        Gate::authorize('cash.view');
        $this->assertInStore($store, $shift);

        return ApiResponse::success($this->detail($request, $shift));
    }

    public function store(OpenCashShiftRequest $request, Store $store, OpenCashShift $open): JsonResponse
    {
        Gate::authorize('cash.manage');

        $shift = $open->execute($store, $this->user($request), $request->integer('opening_float'), $request->input('note'));

        return ApiResponse::created($this->detail($request, $shift), 'Cash drawer opened');
    }

    public function movement(CashMovementRequest $request, Store $store, CashShift $shift, RecordCashMovement $record): JsonResponse
    {
        Gate::authorize('cash.manage');
        $this->assertInStore($store, $shift);

        $record->execute(
            $shift,
            $this->user($request),
            CashMovementType::from($request->string('type')->toString()),
            $request->integer('amount'),
            $request->string('reason')->toString(),
        );

        return ApiResponse::created($this->detail($request, $shift), 'Recorded');
    }

    public function close(CloseCashShiftRequest $request, Store $store, CashShift $shift, CloseCashShift $close): JsonResponse
    {
        Gate::authorize('cash.manage');
        $this->assertInStore($store, $shift);

        $closed = $close->execute($shift, $this->user($request), $request->integer('counted_cash'), $request->input('note'));

        return ApiResponse::success($this->detail($request, $closed), 'Cash drawer closed');
    }

    private function detail(Request $request, CashShift $shift): CashShiftDetailResource
    {
        return new CashShiftDetailResource($shift->refresh()->load(['store:id,name', 'opener:id,name', 'closer:id,name', 'movements.creator:id,name']));
    }

    private function authorizeAny(Request $request): void
    {
        $user = $this->user($request);
        abort_unless($user->can('cash.manage') || $user->can('cash.view'), 403);
    }

    private function assertInStore(Store $store, CashShift $shift): void
    {
        if ($shift->store_id !== $store->id) {
            throw new NotFoundHttpException;
        }
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
