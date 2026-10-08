<?php

namespace App\Support;

use App\Models\User;

/** A valid manager approval: who approved, and the token's single-use id (stored on the order). */
final class VerifiedDiscountApproval
{
    public function __construct(public readonly User $approver, public readonly string $nonce) {}
}
