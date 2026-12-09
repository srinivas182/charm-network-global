<?php

declare(strict_types=1);

namespace App\Http\Controllers\Join;

use App\Domain\Commerce\Address;
use App\Domain\Commerce\CardDetails;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Enrollment\EnrollmentDraft;
use App\Domain\Enrollment\EnrollmentService;
use App\Domain\Enrollment\JoinCheckout;
use App\Domain\Integrations\IntegrationNotConfigured;
use App\Domain\Members\Member;
use App\Domain\Members\SponsorResolver;
use App\Domain\Members\UsernamePolicy;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Security\LogSmsVerifier;
use App\Domain\Security\PhoneNumber;
use App\Domain\Security\SmsDeliveryFailed;
use App\Domain\Security\TwoFactorService;
use App\Domain\Tax\TaxUnavailable;
use App\Http\Auth\SignInFlow;
use App\Http\Controllers\LandingController;
use App\Models\User;
use App\Notifications\ResumeJoinLink;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * D1 · Join and checkout, steps 1–3 (account → phone → annual plan & agreements).
 * Progress is saved after each step and can be resumed from the emailed link.
 * Step 4 (Books Package and payment) is added in Week 2 with NMI.
 */
final class JoinController
{
    private const SESSION = 'enrollment.draft_id';

    public function __construct(
        private readonly EnrollmentService $enrollment,
        private readonly SponsorResolver $sponsors,
        private readonly TwoFactorService $twoFactor,
        private readonly CompPlanRepository $plans,
    ) {}

    public function account(Request $request): Response|RedirectResponse
    {
        $draft = $this->draft($request);

        if ($draft !== null) {
            return redirect()->route('join.'.$draft->step);
        }

        return Inertia::render('join/account', [
            'sponsor' => $this->sponsorProps($this->sponsors->resolveOrRoot(LandingController::rememberedSponsorId($request))),
        ]);
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email:rfc', 'max:191', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::defaults()],
            'username' => ['nullable', 'string', 'max:30', function (string $attribute, mixed $value, \Closure $fail): void {
                $problem = is_string($value) && $value !== '' ? UsernamePolicy::problem($value) : null;
                if ($problem !== null) {
                    $fail($problem);
                }
            }],
        ]);

        $sponsor = $this->sponsors->resolveOrRoot(LandingController::rememberedSponsorId($request));
        [$draft, $token] = $this->enrollment->start([
            'name' => (string) $data['name'],
            'email' => (string) $data['email'],
            'password' => (string) $data['password'],
            'username' => isset($data['username']) ? (string) $data['username'] : null,
        ], $sponsor);

        $request->session()->put(self::SESSION, $draft->id);

        $sponsor->loadMissing('user:id,name');
        Notification::route('mail', $draft->email)->notify(new ResumeJoinLink(route('join.resume', $token), $sponsor->user->name));

        return redirect()->route('join.phone');
    }

    public function phone(Request $request): Response|RedirectResponse
    {
        $draft = $this->requireDraft($request, EnrollmentDraft::STEP_PHONE);
        if ($draft instanceof RedirectResponse) {
            return $draft;
        }

        return Inertia::render('join/phone', [
            'sponsor' => $this->sponsorProps($draft->sponsor),
            'codeSentTo' => $draft->phone_e164 === null ? null : PhoneNumber::mask($draft->phone_e164),
            'devCode' => $draft->phone_e164 === null ? null : LogSmsVerifier::localHint($draft->phone_e164),
        ]);
    }

    public function sendPhoneCode(Request $request): RedirectResponse
    {
        $draft = $this->requireDraft($request, EnrollmentDraft::STEP_PHONE);
        if ($draft instanceof RedirectResponse) {
            return $draft;
        }

        $phone = PhoneNumber::normalise((string) $request->validate(['phone' => ['required', 'string', 'max:25']])['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'Enter a mobile number with its country code, e.g. +1 555 123 4567.']);
        }

        if (User::query()->where('phone_e164', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => 'This phone number is already linked to an account. Please sign in instead.']);
        }

        $draft->forceFill(['phone_e164' => $phone])->save();

        try {
            $wait = $this->twoFactor->send($phone);
        } catch (SmsDeliveryFailed $e) {
            throw ValidationException::withMessages(['phone' => $e->getMessage()]);
        }

        return back()->with('status', $wait === 0 ? 'code-sent' : "wait:{$wait}");
    }

    public function verifyPhone(Request $request): RedirectResponse
    {
        $draft = $this->requireDraft($request, EnrollmentDraft::STEP_PHONE);
        if ($draft instanceof RedirectResponse) {
            return $draft;
        }

        $code = (string) $request->validate(['code' => ['required', 'string', 'max:12']])['code'];

        if ($draft->phone_e164 === null) {
            throw ValidationException::withMessages(['phone' => 'Enter your mobile number first.']);
        }

        if ($this->twoFactor->isLocked($draft->phone_e164)) {
            throw ValidationException::withMessages(['code' => 'Too many wrong codes. Please wait 15 minutes and try again.']);
        }

        if (! $this->twoFactor->verify($draft->phone_e164, $code)) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the latest text message and try again.']);
        }

        $this->enrollment->phoneVerified($draft, $draft->phone_e164);

        return redirect()->route('join.plan');
    }

    public function plan(Request $request): Response|RedirectResponse
    {
        $draft = $this->requireDraft($request, EnrollmentDraft::STEP_PLAN);
        if ($draft instanceof RedirectResponse) {
            return $draft;
        }

        return Inertia::render('join/plan', [
            'sponsor' => $this->sponsorProps($draft->sponsor),
            'prices' => $this->plans->current()->publicPrices(),
        ]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $draft = $this->requireDraft($request, EnrollmentDraft::STEP_PLAN);
        if ($draft instanceof RedirectResponse) {
            return $draft;
        }

        $data = $request->validate([
            'annual_plan' => ['required', Rule::in([Member::PLAN_LUMP_SUM, Member::PLAN_INSTALMENTS])],
            'distributor_agreement' => ['accepted'],
            'cancellation_right' => ['accepted'],
            'income_disclosure' => ['accepted'],
            'age_18' => ['accepted'],
            'sms_consent' => ['boolean'],
        ], [
            'age_18.accepted' => 'You must be 18 or older to join.',
            '*.accepted' => 'Please read and accept this to continue.',
        ]);

        $this->enrollment->savePlan($draft, $data['annual_plan'], (bool) ($data['sms_consent'] ?? false));

        return redirect()->route('join.books');
    }

    /** Step 4: Books choice, shipping address, card and order summary. */
    public function books(Request $request): Response|RedirectResponse
    {
        $draft = $this->requireDraft($request, EnrollmentDraft::STEP_BOOKS);
        if ($draft instanceof RedirectResponse) {
            return $draft;
        }

        $tokenizationKey = null;

        try {
            $tokenizationKey = app(PaymentGateway::class)->tokenizationKey();
        } catch (IntegrationNotConfigured) {
            // Card payments are not set up yet; the page explains and disables Pay.
        }

        return Inertia::render('join/books', [
            'sponsor' => $this->sponsorProps($draft->sponsor),
            'prices' => $this->plans->current()->publicPrices(),
            'annualPlan' => $draft->annual_plan,
            'name' => $draft->name,
            'tokenizationKey' => $tokenizationKey,
            'paymentsReady' => $tokenizationKey !== null || ! app()->isProduction(),
            'checkoutKey' => (string) Str::uuid(),
        ]);
    }

    public function quote(Request $request, JoinCheckout $checkout): JsonResponse
    {
        $draft = $this->requireDraft($request, EnrollmentDraft::STEP_BOOKS);
        abort_if($draft instanceof RedirectResponse, 409);

        $data = $request->validate(Address::rules());

        try {
            return response()->json(['quote' => $checkout->quote($draft, Address::fromArray($data['ship_to']))->toArray()]);
        } catch (TaxUnavailable $e) {
            throw ValidationException::withMessages(['ship_to.postal_code' => $e->getMessage()]);
        }
    }

    public function pay(Request $request, JoinCheckout $checkout, SignInFlow $signIn): RedirectResponse
    {
        $draft = $this->requireDraft($request, EnrollmentDraft::STEP_BOOKS);
        if ($draft instanceof RedirectResponse) {
            return $draft;
        }

        $data = $request->validate(Address::rules() + CardDetails::rules() + [
            'autoship' => ['required', 'boolean'],
            'checkout_key' => ['required', 'uuid'],
        ]);

        try {
            [$member, $result] = $checkout->pay(
                $draft,
                (bool) $data['autoship'],
                Address::fromArray($data['ship_to']),
                CardDetails::fromArray($data['card']),
                (string) $data['checkout_key'],
                ['ip' => $request->ip(), 'user_agent' => $request->userAgent()],
            );
        } catch (TaxUnavailable|IntegrationNotConfigured $e) {
            throw ValidationException::withMessages(['card' => $e->getMessage()]);
        }

        if ($member === null) {
            throw ValidationException::withMessages(['card' => $result->memberMessage()]);
        }

        $request->session()->forget(self::SESSION);
        $member->loadMissing('user');
        event(new Registered($member->user));

        $signIn->complete($request, $member->user, remember: false, trustDevice: false);

        return redirect()->route('join.done');
    }

    public function done(Request $request): Response
    {
        $member = $request->user()->member ?? abort(404);

        return Inertia::render('join/done', [
            'memberId' => $member->id,
            'link' => url('/'.$member->linkSlug()),
            'shopLink' => rtrim((string) config('cng.shop_url'), '/').'/?ref='.$member->linkSlug(),
            'autoshipOn' => $member->subscription?->next_charge_on->toDateString(),
        ]);
    }

    public function resume(Request $request, string $token): RedirectResponse
    {
        $draft = $this->enrollment->findByResumeToken($token);

        if ($draft === null) {
            return redirect()->route('join')->with('status', 'That link has expired or was already used. Please start again.');
        }

        $request->session()->put(self::SESSION, $draft->id);

        return redirect()->route('join.'.$draft->step);
    }

    private function draft(Request $request): ?EnrollmentDraft
    {
        $id = $request->session()->get(self::SESSION);
        $draft = is_string($id) ? EnrollmentDraft::query()->with('sponsor.user:id,name')->find($id) : null;

        return $draft !== null && $draft->isUsable() ? $draft : null;
    }

    private function requireDraft(Request $request, string $step): EnrollmentDraft|RedirectResponse
    {
        $draft = $this->draft($request);

        if ($draft === null) {
            return redirect()->route('join');
        }

        return $draft->step === $step ? $draft : redirect()->route('join.'.$draft->step);
    }

    /** @return array{id: int, name: string, isRoot: bool} */
    private function sponsorProps(Member $sponsor): array
    {
        $sponsor->loadMissing('user:id,name');

        return ['id' => $sponsor->id, 'name' => $sponsor->user->name, 'isRoot' => $sponsor->isRoot()];
    }
}
