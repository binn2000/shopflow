<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Exports\RequestExport;
use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Enums\ExportType;
use App\Http\Controllers\Controller;
use App\Http\Resources\ExportResource;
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
    public function store(Request $request, Store $store, RequestExport $requestExport): JsonResponse
    {
        Gate::authorize('reports.view');
        $data = $request->validate(['type' => ['required', Rule::enum(ExportType::class)]]);
        $type = ExportType::from($data['type']);
        $period = $type->hasPeriod() ? ReportPeriod::fromRequest($request) : null;
        $user = $this->user($request);

        $export = $requestExport->execute($store, $user, $type, $period);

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

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
