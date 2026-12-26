<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Payouts\PaymentureProvider;
use App\Domain\Payouts\PayoutMode;
use App\Domain\Payouts\PayoutProviders;
use App\Domain\Payouts\PayoutService;
use App\Domain\Payouts\TestPaymentureWallet;
use App\Models\User;
use App\Support\Money\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Throwable;

/** Sprint 24e · "Open my Paymenture wallet": a one-time sign-in link from Paymenture (SSO), no password. */
final class PaymentureWalletController
{
    public function __invoke(Request $request, PayoutProviders $providers, PayoutService $payouts, PaymentureProvider $paymenture, PayoutMode $mode, TestPaymentureWallet $test): RedirectResponse|Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->member !== null, 403);

        $account = $providers->chosen() === 'paymenture' ? $payouts->account($user->member) : null;

        if ($account === null) {
            return redirect()->route('member.wallet')->with('status', __('Link your Paymenture account first.'));
        }

        // Sprint 28a · before Paymenture is connected, show the simulated wallet so the flow can be tried.
        if ($mode->current() === PayoutMode::TEST) {
            return Inertia::render('paymenture-test-wallet', [
                'balance' => $test->balance($user->member),
                'credited' => $test->credits($user->member),
                'withdrawn' => $test->withdrawn($user->member),
                'history' => $test->history($user->member),
                'account' => $account->masked(),
            ]);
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

    /** Sprint 28a · test mode only: "withdraw to bank" from the simulated wallet. Nothing is sent anywhere. */
    public function withdraw(Request $request, PayoutMode $mode, TestPaymentureWallet $test): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->member !== null, 403);
        abort_unless($mode->current() === PayoutMode::TEST, 404);
        $data = $request->validate(['amount' => ['required', 'string', 'regex:/^\$?[0-9,]{1,9}(\.[0-9]{1,2})?$/'], 'bank_last4' => ['required', 'digits:4']]);
        try {
            $test->withdraw($user->member, Money::of(str_replace([',', '$', ' '], '', (string) $data['amount']))->cents, (string) $data['bank_last4']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['amount' => __($e->getMessage())]);
        }

        return back()->with('status', __('Test withdrawal recorded. In live mode Paymenture sends this to your bank.'));
    }
}
