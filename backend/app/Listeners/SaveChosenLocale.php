<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;

/** A language picked on the sign-in page becomes the account's language. */
class SaveChosenLocale
{
    public function handle(Login $event): void
    {
        $locale = session()->pull('locale');

        if (is_string($locale) && $event->user instanceof User) {
            $event->user->forceFill(['locale' => $locale])->saveQuietly();
        }
    }
}
