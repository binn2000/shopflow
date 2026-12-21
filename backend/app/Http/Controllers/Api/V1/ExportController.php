<?php

namespace App\Http\Controllers\Api\V1;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\ExportStatus;
use App\Enums\ExportType;
use App\Http\Controllers\Controller;
use App\Http\Resources\ExportResource;
use App\Jobs\GenerateExport;
use App\Models\Export;
use App\Models\Store;
use App\Models\User;
use App\Reports\ReportPeriod;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Background CSV exports (TASK-028, ADR-024).
 *
 * POST /stores/{store}/exports queues one (reports.view + store access); the requester lists their own
 * exports, asks for a short-lived signed download link, and the app opens it. The download route itself is
 * not behind a bearer token (a browser/OS handler opens it): the signature is the authorisation, it is only
 * issued to the requester and expires in a few minutes.
 */
class ExportController extends Controller
{
    public function store(Request $request, Store $store): JsonResponse
    {
        Gate::authorize('reports.view');
        $data = $request->validate(['type' => ['required', Rule::enum(ExportType::class)]]);
        $type = ExportType::from($data['type']);
        $period = $type->hasPeriod() ? ReportPeriod::fromRequest($request) : null;
        $user = $this->user($request);

        $max = (int) config('exports.max_pending_per_user');
        if (Export::query()->where('user_id', $user->id)->whereIn('status', [ExportStatus::Pending->value, ExportStatus::Processing->value])->count() >= $max) {
            throw ValidationException::withMessages(['type' => __('You already have :max exports in progress. Wait for one to finish.', ['max' => $max])]);
        }

        $export = new Export;
        $export->forceFill([
            'company_id' => $store->company_id,
            'store_id' => $store->id,
            'user_id' => $user->id,
            'type' => $type,
            'status' => ExportStatus::Pending,
            'from_date' => $period?->from->toDateString(),
            'to_date' => $period?->to->toDateString(),
            'file_name' => $this->fileName($type, $store, $period),
            'expires_at' => now()->addDays((int) config('exports.retention_days')),
        ])->save();

        Audit::record(
            AuditEvent::ExportRequested,
            "{$user->name} requested a {$type->label()} export for {$store->name}",
            $export,
            $user,
            $store->id,
            context: ['type' => $type->value, 'from' => $period?->from->toDateString(), 'to' => $period?->to->toDateString()],
        );

        GenerateExport::dispatch($export->id);

        return ApiResponse::success(new ExportResource($export->refresh()->load('store')), 'Export queued', 202);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $exports = Export::query()
            ->where('user_id', $this->user($request)->id)
            ->with('store')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::paginated($exports, ExportResource::class);
    }

    public function show(Request $request, Export $export): JsonResponse
    {
        return ApiResponse::success(new ExportResource($this->own($request, $export)->load('store')));
    }

    /** A signed URL valid for exports.link_minutes; only for the requester and only while downloadable. */
    public function link(Request $request, Export $export): JsonResponse
    {
        $user = $this->user($request);
        $export = $this->own($request, $export);
        Gate::authorize('reports.view');
        if (! $user->canAccessStore($export->store)) {
            abort(403);
        }
        if (! $export->isDownloadable()) {
            throw new ConflictHttpException($export->isExpired() ? 'This export has expired.' : 'This export is not ready yet.');
        }

        $expires = now()->addMinutes((int) config('exports.link_minutes'));
        Audit::record(AuditEvent::ExportLinkIssued, "{$user->name} opened export {$export->file_name}", $export, $user, $export->store_id);

        return ApiResponse::success([
            'url' => URL::temporarySignedRoute('exports.download', $expires, ['export' => $export->id]),
            'file_name' => $export->file_name,
            'expires_at' => $expires->toIso8601String(),
        ]);
    }

    /** Public route guarded by the `signed` middleware. */
    public function download(Export $export): StreamedResponse
    {
        $disk = Storage::disk((string) config('exports.disk'));
        if (! $export->isDownloadable() || ! $disk->exists((string) $export->file_path)) {
            throw new NotFoundHttpException;
        }

        return $disk->download((string) $export->file_path, (string) $export->file_name, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Another user's export is a 404, same as a missing one. */
    private function own(Request $request, Export $export): Export
    {
        if ($export->user_id !== $this->user($request)->id) {
            throw new NotFoundHttpException;
        }

        return $export;
    }

    private function fileName(ExportType $type, Store $store, ?ReportPeriod $period): string
    {
        $code = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $store->code) ?: "store{$store->id}";
        $range = $period === null
            ? ReportPeriod::today()->toDateString()
            : ($period->from->equalTo($period->to) ? $period->from->toDateString() : $period->from->toDateString().'_'.$period->to->toDateString());

        return "{$type->value}-{$code}-{$range}.csv";
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
