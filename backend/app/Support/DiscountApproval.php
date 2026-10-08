<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Manager approval for a discount above the cashier limit (ADR-019).
 * The token is encrypted + MAC'd by Laravel (APP_KEY), so it cannot be forged or altered.
 * Checkout (TASK-017) verifies it again: same company, not expired, approver still allowed.
 */
final class DiscountApproval
{
    /**
     * @return array{token: string, approver: array{id: int, name: string}, expires_at: string}
     */
    public static function issue(User $approver, int $companyId, int $cashierId): array
    {
        $expires = now()->addMinutes((int) config('pos.discount_approval_ttl_minutes'));
        $token = Crypt::encryptString(json_encode([
            'approver_id' => $approver->id,
            'company_id' => $companyId,
            'cashier_id' => $cashierId,
            'expires_at' => $expires->getTimestamp(),
        ], JSON_THROW_ON_ERROR));

        return [
            'token' => $token,
            'approver' => ['id' => $approver->id, 'name' => $approver->name],
            'expires_at' => $expires->toIso8601String(),
        ];
    }

    /**
     * The approver if the token is valid for this company/cashier and the approver may still override.
     */
    public static function verify(?string $token, int $companyId, int $cashierId): ?User
    {
        if ($token === null || $token === '') {
            return null;
        }

        try {
            $data = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }

        if (! is_array($data)
            || ($data['company_id'] ?? null) !== $companyId
            || ($data['cashier_id'] ?? null) !== $cashierId
            || ($data['expires_at'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $approver = User::find($data['approver_id'] ?? 0);

        return $approver !== null && $approver->can('orders.discount_override') ? $approver : null;
    }
}
