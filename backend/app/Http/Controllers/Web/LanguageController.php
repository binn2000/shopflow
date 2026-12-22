<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The admin panel's language switch: saved on the account, or kept in the session until sign-in. */
class LanguageController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        abort_if(SetLocale::supported($locale) === null, 404);

        /** @var User|null $user */
        $user = $request->user();

        if ($user !== null) {
            $user->forceFill(['locale' => $locale])->saveQuietly();
        } else {
            $request->session()->put('locale', $locale);
        }

        return redirect()->back(fallback: '/admin');
    }
}
