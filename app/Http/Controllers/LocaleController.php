<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Locale\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Switches the language for this browser and, when signed in, for the account (emails and alerts too). */
final class LocaleController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate(['locale' => ['required', Rule::in(array_keys(Locales::SUPPORTED))]]);
        $user = $request->user();

        if ($user instanceof User) {
            $user->forceFill(['locale' => $data['locale']])->save();
        }

        return back()->withCookie(cookie()->forever(Locales::COOKIE, (string) $data['locale'], secure: (bool) config('session.secure'), httpOnly: true, sameSite: 'lax'));
    }
}
