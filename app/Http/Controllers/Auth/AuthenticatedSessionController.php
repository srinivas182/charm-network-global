<?php

namespace App\Http\Controllers\Auth;

use App\Http\Auth\SignInFlow;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
        ]);
    }

    /** Step 1 of sign-in: check the password, then ask for the SMS code. */
    public function store(LoginRequest $request, SignInFlow $flow): RedirectResponse
    {
        return $flow->begin($request, $request->validateCredentials(), $request->boolean('remember'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // The next sign-in on this browser starts on the home page, not the page open at sign-out.
        Cookie::queue(Cookie::make(SignInFlow::SIGNED_OUT_COOKIE, '1', 60 * 24, httpOnly: true, sameSite: 'lax'));

        return redirect()->route('login');
    }
}
