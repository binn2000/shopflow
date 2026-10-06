<?php

namespace App\Actions\Auth;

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

            throw new AuthenticationException('Invalid credentials.');
        }

        if (! Hash::check($password, $user->password)) {
            throw new AuthenticationException('Invalid credentials.');
        }

        return [
            'user' => $user,
            'token' => $user->createToken($deviceName)->plainTextToken,
        ];
    }
}
