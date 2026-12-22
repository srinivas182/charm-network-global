<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Payouts\PaymentureProvider;
use App\Domain\Payouts\PayoutProviders;
use App\Domain\Payouts\PayoutService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/** Sprint 24e · "Open my Paymenture wallet": a one-time sign-in link from Paymenture (SSO), no password. */
final class PaymentureWalletController
{
    public function __invoke(Request $request, PayoutProviders $providers, PayoutService $payouts, PaymentureProvider $paymenture): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->member !== null, 403);

        $account = $providers->chosen() === 'paymenture' ? $payouts->account($user->member) : null;

        if ($account === null) {
            return redirect()->route('member.wallet')->with('status', __('Link your Paymenture account first.'));
        }

        try {
            $url = $paymenture->walletLoginUrl($account);
        } catch (Throwable $e) {
            report($e);
            $url = null;
        }

        return $url === null
            ? redirect()->route('member.wallet')->with('status', __('Paymenture could not open your wallet just now. Please try again, or sign in at Paymenture directly.'))
            : redirect()->away($url);
    }
}
