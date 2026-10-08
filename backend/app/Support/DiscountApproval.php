<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Manager approval for a discount above the cashier limit (ADR-019/020).
 * The token is encrypted + MAC'd by Laravel (APP_KEY), so it cannot be forged or altered.
 *
 * It is bound to one sale: company, cashier, store, the sale's idempotency key and the cart
 * fingerprint (variants, quantities, discounts — SaleFingerprint::cart). Checkout verifies all of
 * them again, checks the approver may still override, and stores the token's nonce on the order
 * under a unique index, so a token can be used for exactly one order.
 */
final class DiscountApproval
{
    /**
     * @return array{token: string, approver: array{id: int, name: string}, expires_at: string}
     */
    public static function issue(User $approver, int $companyId, int $cashierId, int $storeId, string $saleKey, string $cartHash): array
    {
        $expires = now()->addMinutes((int) config('pos.discount_approval_ttl_minutes'));
        $token = Crypt::encryptString(json_encode([
            'nonce' => bin2hex(random_bytes(16)),
            'approver_id' => $approver->id,
            'company_id' => $companyId,
            'cashier_id' => $cashierId,
            'store_id' => $storeId,
            'sale_key' => $saleKey,
            'cart_hash' => $cartHash,
            'expires_at' => $expires->getTimestamp(),
        ], JSON_THROW_ON_ERROR));

        return [
            'token' => $token,
            'approver' => ['id' => $approver->id, 'name' => $approver->name],
            'expires_at' => $expires->toIso8601String(),
        ];
    }

    /**
     * The approval if the token matches this exact sale and the approver may still override.
     * Whether the nonce was already used is checked by the caller (checkout).
     */
    public static function verify(?string $token, int $companyId, int $cashierId, int $storeId, string $saleKey, string $cartHash): ?VerifiedDiscountApproval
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
            || ! is_string($data['nonce'] ?? null)
            || ($data['company_id'] ?? null) !== $companyId
            || ($data['cashier_id'] ?? null) !== $cashierId
            || ($data['store_id'] ?? null) !== $storeId
            || ! hash_equals((string) ($data['sale_key'] ?? ''), $saleKey)
            || ! hash_equals((string) ($data['cart_hash'] ?? ''), $cartHash)
            || ($data['expires_at'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $approver = User::find($data['approver_id'] ?? 0);
        if ($approver === null || ! $approver->can('orders.discount_override')
            || (! $approver->isSuperAdmin() && $approver->company_id !== $companyId)) {
            return null;
        }

        return new VerifiedDiscountApproval($approver, $data['nonce']);
    }
}
