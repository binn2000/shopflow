<?php

namespace App\Support;

use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

/**
 * Resolves the company a company-scoped request (catalog, customers, ...) operates on.
 * Company users → their own company. Super Admin (no company) → must send X-Company-Id.
 */
final class CompanyContext
{
    public const HEADER = 'X-Company-Id';

    /**
     * @throws AuthorizationException
     */
    public static function id(Request $request): int
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->company_id !== null) {
            return $user->company_id;
        }

        $header = $request->header(self::HEADER);
        if ($user->isSuperAdmin() && is_string($header) && ctype_digit($header)
            && Company::whereKey((int) $header)->exists()) {
            return (int) $header;
        }

        throw new AuthorizationException('No company context.');
    }
}
