<?php

declare(strict_types=1);

namespace App\Domain\Enrollment;

use App\Domain\Marketing\Consents;
use App\Domain\Members\Member;
use App\Domain\Members\MemberRegistrar;
use App\Domain\Members\SponsorResolver;
use App\Domain\Members\UsernamePolicy;
use App\Models\User;
use App\Notifications\TeamMemberJoined;
use App\Support\Locale\Locales;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Join flow (D1), steps 1–3. Step 4 (Books Package and payment) plugs in when
 * NMI arrives in Week 2; until then a completed join creates a PENDING member.
 */
final class EnrollmentService
{
    public const DRAFT_DAYS = 7;

    public function __construct(
        private readonly MemberRegistrar $registrar,
        private readonly SponsorResolver $sponsors,
        private readonly AgreementRecorder $agreements,
    ) {}

    /**
     * Step 1: account details. Returns the draft and the plain resume token (emailed, never stored).
     *
     * @param  array{name: string, email: string, password: string, username?: string|null, country?: string}  $data
     * @return array{0: EnrollmentDraft, 1: string}
     */
    public function start(array $data, Member $sponsor): array
    {
        $token = Str::random(48);

        $draft = EnrollmentDraft::create([
            'resume_token_hash' => hash('sha256', $token),
            'sponsor_id' => $sponsor->id,
            'step' => EnrollmentDraft::STEP_PHONE,
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'password_hash' => bcrypt($data['password']),
            'username' => isset($data['username']) && $data['username'] !== '' ? UsernamePolicy::normalise($data['username']) : null,
            'country' => $data['country'] ?? 'US',
            'expires_at' => now()->addDays(self::DRAFT_DAYS),
        ]);

        return [$draft, $token];
    }

    public function findByResumeToken(string $token): ?EnrollmentDraft
    {
        $draft = EnrollmentDraft::query()->where('resume_token_hash', hash('sha256', $token))->first();

        return $draft !== null && $draft->isUsable() ? $draft : null;
    }

    /** Step 2 complete: the phone number was verified by SMS code. */
    public function phoneVerified(EnrollmentDraft $draft, string $phoneE164): void
    {
        $draft->forceFill([
            'phone_e164' => $phoneE164,
            'phone_verified_at' => now(),
            'step' => EnrollmentDraft::STEP_PLAN,
        ])->save();
    }

    /**
     * Step 3: annual plan + agreements → create the account and place the member.
     *
     * @param  array{ip: string|null, user_agent: string|null}  $context
     */
    /** Step 3: annual plan and agreements. Nothing is created until payment in step 4. */
    public function savePlan(EnrollmentDraft $draft, string $annualPlan, bool $smsConsent, bool $marketingSms = false, bool $marketingEmail = false, bool $countryTerms = false): void
    {
        if ($draft->phone_verified_at === null || $draft->phone_e164 === null) {
            throw ValidationException::withMessages(['phone' => 'Please verify your phone number first.']);
        }

        $draft->forceFill([
            'annual_plan' => $annualPlan,
            'sms_consent' => $smsConsent,
            'marketing_sms' => $marketingSms,
            'marketing_email' => $marketingEmail,
            'country_terms' => $countryTerms,
            'agreements_accepted_at' => now(),
            'step' => EnrollmentDraft::STEP_BOOKS,
        ])->save();
    }

    /** Checked before charging the card, so a taken email or phone never gets charged. */
    public function assertCanComplete(EnrollmentDraft $draft): void
    {
        if (! $draft->isUsable() || $draft->agreements_accepted_at === null || $draft->annual_plan === null) {
            throw ValidationException::withMessages(['card' => 'This sign-up has already been completed or has expired.']);
        }

        $this->assertStillAvailable($draft);
    }

    /**
     * Creates the account and member after payment approval. Runs inside the join
     * payment's transaction; the member stays pending until the Books purchase activates it.
     *
     * @param  array{ip?: string|null, user_agent?: string|null}  $context
     */
    public function complete(EnrollmentDraft $draft, array $context): Member
    {
        $locked = EnrollmentDraft::query()->whereKey($draft->id)->lockForUpdate()->firstOrFail();
        $this->assertCanComplete($locked);

        $user = new User(['name' => $locked->name, 'email' => $locked->email]);
        $user->forceFill([
            'password' => $locked->password_hash,
            'phone_e164' => $locked->phone_e164,
            'phone_verified_at' => $locked->phone_verified_at,
            'locale' => Locales::normalise(app()->getLocale()), // the language they joined in
        ]);
        $user->save(); // the "hashed" cast keeps an already-hashed password as is

        // The sponsor may have been forfeited while this join was open: fall back to root.
        $sponsor = $locked->sponsor->canSponsor() ? $locked->sponsor : $this->sponsors->root();
        $member = $this->registrar->register($user, $sponsor, $locked->username, (string) $locked->annual_plan);
        $member->forceFill(['country' => $locked->country ?? 'US'])->save();

        $this->agreements->recordJoin($user, $locked->sms_consent, $context + ['accepted_at' => $locked->agreements_accepted_at]);
        if ($locked->country_terms) {
            $this->agreements->recordCountryTerms($user, (string) $locked->country, $context + ['accepted_at' => $locked->agreements_accepted_at]);
        }
        app(Consents::class)->recordAtJoin($user, $locked->marketing_sms, $locked->marketing_email, $context);

        $sponsor->user->notify((new TeamMemberJoined($user->name, $member->id))->afterCommit());

        $locked->forceFill(['step' => EnrollmentDraft::STEP_DONE, 'member_id' => $member->id])->save();

        return $member;
    }

    private function assertStillAvailable(EnrollmentDraft $draft): void
    {
        $errors = [];

        if (User::query()->where('email', $draft->email)->exists()) {
            $errors['email'] = 'An account with this email already exists. Please sign in instead.';
        }

        if ($draft->phone_e164 !== null && User::query()->where('phone_e164', $draft->phone_e164)->exists()) {
            $errors['phone'] = 'This phone number is already linked to an account.';
        }

        if ($draft->username !== null && Member::query()->where('username', $draft->username)->exists()) {
            $errors['username'] = 'That link name was just taken. Please choose another from your security settings after joining.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
