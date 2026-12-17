<?php

namespace App\Actions\Auth;

use App\Audit\Audit;
use App\Enums\AuditEvent;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Hash;

class LoginUser
{
    /**
     * Verify credentials and issue a Sanctum personal access token.
     *
     * @return array{user: User, token: string}
     *
     * @throws AuthenticationException
     */
    public function execute(string $email, string $password, string $deviceName = 'mobile'): array
    {
        $user = User::where('email', $email)->first();

        // Burn a hash on unknown emails so response time does not reveal whether the account exists.
        if (! $user) {
            Hash::make($password);
            $this->failed($email, null);

            throw new AuthenticationException('Invalid credentials.');
        }

        if (! Hash::check($password, $user->password)) {
            $this->failed($email, $user);

            throw new AuthenticationException('Invalid credentials.');
        }

        // Same answer as a wrong password: the response does not say the account exists but is switched off.
        if (! $user->is_active) {
            $this->failed($email, $user);

            throw new AuthenticationException('Invalid credentials.');
        }

        Audit::record(AuditEvent::AuthLogin, "{$user->name} signed in", $user, $user, context: ['device' => $deviceName]);

        return [
            'user' => $user,
            'token' => $user->createToken($deviceName)->plainTextToken,
        ];
    }

    /**
     * Failed attempts are audited without the password and without telling unknown and known accounts apart
     * in the entry itself (the same summary and context; only the owning company differs).
     */
    private function failed(string $email, ?User $user): void
    {
        Audit::record(
            AuditEvent::AuthLoginFailed,
            'Failed sign-in attempt',
            $user,
            companyId: $user?->company_id,
            context: ['email' => mb_strtolower(mb_substr($email, 0, 255))],
        );
    }
}
