<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Payouts\PayoutService;
use App\Http\Auth\StepUpCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** D8 · Link or change the payout account. Always confirmed with an SMS code. */
final class PayoutAccountController
{
    use CurrentMember;

    public function __invoke(Request $request, PayoutService $payouts, StepUpCode $stepUp): RedirectResponse
    {
        $data = $request->validate([
            'account_ref' => ['required', 'string', 'min:3', 'max:120'],
            'code' => ['required', 'string', 'max:12'],
        ]);
        $stepUp->verify($this->user($request), $data['code']);
        $payouts->linkAccount($this->member($request), (string) $data['account_ref'], $this->user($request));

        return back()->with('status', 'Payout account saved.');
    }
}
