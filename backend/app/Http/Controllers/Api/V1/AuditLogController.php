<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuditEvent;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Reports\ReportPeriod;
use App\Support\ApiResponse;
use App\Support\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Read-only audit trail of the user's company (TASK-027, ADR-025). Permission audit.view (Owner).
 * Users who cannot access every store only see entries of their stores and company-wide ones.
 */
class AuditLogController extends Controller
{
    /** Subjects whose changes are recorded automatically (morph aliases). */
    private const MODEL_SUBJECTS = ['product', 'product_variant', 'customer', 'supplier', 'category', 'brand', 'unit', 'store', 'user'];

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('audit.view');
        $data = $request->validate([
            'event' => ['sometimes', 'string', 'max:64'],
            'subject_type' => ['sometimes', 'string', 'max:40'],
            'subject_id' => ['sometimes', 'integer'],
            'user_id' => ['sometimes', 'integer'],
            'store_id' => ['sometimes', 'integer'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $tz = ReportPeriod::timezone();
        $q = trim((string) ($data['q'] ?? ''));
        $logs = $this->scoped($request)
            ->when(isset($data['event']), fn (Builder $b) => $b->where('event', $data['event']))
            ->when(isset($data['subject_type']), fn (Builder $b) => $b->where('subject_type', $data['subject_type']))
            ->when(isset($data['subject_id']), fn (Builder $b) => $b->where('subject_id', $data['subject_id']))
            ->when(isset($data['user_id']), fn (Builder $b) => $b->where('user_id', $data['user_id']))
            ->when(isset($data['store_id']), fn (Builder $b) => $b->where('store_id', $data['store_id']))
            ->when($q !== '', fn (Builder $b) => $b->where('summary', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->when(isset($data['from']), fn (Builder $b) => $b->where('created_at', '>=', CarbonImmutable::parse($data['from'], $tz)->startOfDay()->utc()))
            ->when(isset($data['to']), fn (Builder $b) => $b->where('created_at', '<', CarbonImmutable::parse($data['to'], $tz)->addDay()->startOfDay()->utc()))
            ->with('store:id,name')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 30));

        return ApiResponse::paginated($logs, AuditLogResource::class);
    }

    public function show(Request $request, int $auditLog): JsonResponse
    {
        Gate::authorize('audit.view');
        $log = $this->scoped($request)->with('store:id,name')->find($auditLog);
        abort_if($log === null, 404);

        return ApiResponse::success(new AuditLogResource($log));
    }

    /** Event names for the filter: deliberate events plus the automatic `{model}.{verb}` ones. */
    public function events(): JsonResponse
    {
        Gate::authorize('audit.view');

        $events = array_map(fn (AuditEvent $e) => ['value' => $e->value, 'label' => $e->label()], AuditEvent::cases());
        foreach (self::MODEL_SUBJECTS as $subject) {
            foreach (['created', 'updated', 'deleted'] as $verb) {
                $events[] = ['value' => "{$subject}.{$verb}", 'label' => Str::headline($subject).' '.$verb];
            }
        }

        return ApiResponse::success($events);
    }

    /** @return Builder<AuditLog> */
    private function scoped(Request $request): Builder
    {
        /** @var User $user */
        $user = $request->user();

        return AuditLog::query()
            ->where('company_id', CompanyContext::id($request))
            ->when(! $user->isSuperAdmin() && ! $user->hasPermission('stores.access_all'), function (Builder $b) use ($user) {
                $b->where(fn (Builder $w) => $w->whereNull('store_id')->orWhereIn('store_id', $user->stores()->select('stores.id')));
            });
    }
}
