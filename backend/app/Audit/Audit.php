<?php

namespace App\Audit;

use App\Enums\AuditEvent;
use App\Models\AuditLog;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The only writer of the audit trail (ADR-025).
 *
 * - Written synchronously, in the caller's database transaction: an action and its audit entry commit or
 *   roll back together, so there is never an unaudited change nor an entry for something that did not happen.
 *   A failure to write is not swallowed: it fails the action (the audit trail is a control, not a convenience).
 * - The actor is passed explicitly by actions that know it; otherwise the signed-in user (web or API).
 * - Secrets never reach the table: values go through {@see Scrub}.
 */
final class Audit
{
    private static int $paused = 0;

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $context
     */
    public static function record(
        AuditEvent|string $event,
        string $summary,
        ?Model $subject = null,
        ?User $actor = null,
        ?int $storeId = null,
        ?int $companyId = null,
        array $old = [],
        array $new = [],
        array $context = [],
    ): AuditLog {
        $actor ??= self::currentUser();
        $storeId ??= self::attribute($subject, 'store_id');
        $companyId ??= self::attribute($subject, 'company_id')
            ?? $actor->company_id
            ?? ($storeId !== null ? Store::query()->whereKey($storeId)->value('company_id') : null);

        // In the CLI (jobs, seeders) the request is empty: ip and user agent are simply null.
        $request = app()->bound('request') ? request() : null;

        $log = new AuditLog;
        $log->forceFill([
            'company_id' => $companyId,
            'store_id' => $storeId,
            'user_id' => $actor?->id,
            'actor_label' => $actor !== null ? mb_substr("{$actor->name} <{$actor->email}>", 0, 160) : null,
            'event' => $event instanceof AuditEvent ? $event->value : $event,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'summary' => mb_substr($summary, 0, 255),
            'old_values' => $old === [] ? null : Scrub::values($old),
            'new_values' => $new === [] ? null : Scrub::values($new),
            'context' => $context === [] ? null : Scrub::values($context),
            'ip_address' => $request?->ip(),
            'user_agent' => $request !== null ? mb_substr((string) $request->userAgent(), 0, 255) ?: null : null,
        ])->save();

        return $log;
    }

    /**
     * Records a change of an audited model (called by the Audited trait). Only for signed-in actors: seeders,
     * factories and queue jobs are not user actions.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public static function recordModelChange(Model $model, string $verb, string $summary, array $old, array $new): void
    {
        $actor = self::currentUser();
        if ($actor === null || self::$paused > 0) {
            return;
        }

        self::record(
            $model->getMorphClass().'.'.$verb,
            $summary,
            $model,
            $actor,
            old: $old,
            new: $new,
        );
    }

    /** Runs $callback without model-change auditing (bulk maintenance). Explicit audit calls still record. */
    public static function withoutModelAuditing(callable $callback): mixed
    {
        self::$paused++;
        try {
            return $callback();
        } finally {
            self::$paused--;
        }
    }

    private static function currentUser(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    private static function attribute(?Model $model, string $key): ?int
    {
        $value = $model?->getAttribute($key);

        return is_numeric($value) ? (int) $value : null;
    }
}
