<?php

namespace App\Models;

use App\Enums\ExportStatus;
use App\Enums\ExportType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A CSV export requested by a user for one store (ADR-024). Only the requester can see or download it.
 * Changed only by the Export actions and the GenerateExport job.
 *
 * @property ExportType $type
 * @property ExportStatus $status
 * @property Carbon|null $from_date
 * @property Carbon|null $to_date
 * @property Carbon|null $completed_at
 * @property Carbon|null $expires_at
 * @property Carbon $created_at
 */
class Export extends Model
{
    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ExportType::class,
            'status' => ExportStatus::class,
            'from_date' => 'date',
            'to_date' => 'date',
            'rows' => 'integer',
            'size' => 'integer',
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** Ready, not expired and the file is recorded: the only state in which it can be downloaded. */
    public function isDownloadable(): bool
    {
        return $this->status === ExportStatus::Ready && ! $this->isExpired() && $this->file_path !== null;
    }
}
