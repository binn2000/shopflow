<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A management-relevant action committed in a store or company. */
class ManagementActivity implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  array<string, int|string|null>  $data
     */
    public function __construct(
        public readonly int $companyId,
        public readonly ?int $storeId,
        public readonly string $kind,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data,
    ) {}
}
