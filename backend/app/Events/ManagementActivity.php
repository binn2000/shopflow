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
     * @param  array<string, int|string|null>  $params
     */
    public function __construct(
        public readonly int $companyId,
        public readonly ?int $storeId,
        public readonly string $kind,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data,
        /** Values for the `:placeholders` of title and body, filled in each recipient's own language. */
        public readonly array $params = [],
    ) {}
}
