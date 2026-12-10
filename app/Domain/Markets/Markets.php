<?php

declare(strict_types=1);

namespace App\Domain\Markets;

use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Members\Member;
use App\Models\User;
use App\Notifications\MarketOpened;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Which countries are open (A25), and the rules that follow from it:
 *  - only open countries can be chosen when joining, and as a new shipping address;
 *  - members whose country is later closed keep ordering to it (nobody is cut off);
 *  - sanctioned countries can never be opened;
 *  - opening needs the whole checklist; opening and closing are audited with a reason.
 */
final class Markets
{
    public function __construct(private readonly AuditLogger $audit, private readonly CompPlanRepository $plans) {}

    public function find(string $country): ?Market
    {
        return Market::query()->find(strtoupper($country));
    }

    /** @return list<string> */
    public function openCodes(): array
    {
        return array_values(array_map('strval', Market::query()->where('status', Market::OPEN)->orderBy('country')->pluck('country')->all()));
    }

    public function isOpen(string $country): bool
    {
        return $this->find($country)?->isOpen() === true;
    }

    /** Throws when this address country cannot be used for a new order by this member (or a new joiner). */
    public function assertShippable(string $country, ?Member $member): void
    {
        $country = strtoupper($country);
        if (CountryCatalog::isSanctioned($country)) {
            throw new InvalidArgumentException('We cannot ship to this country.');
        }
        if ($this->isOpen($country) || ($member !== null && $member->country === $country)) {
            return;
        }

        throw new InvalidArgumentException('Charm Network Global is not open in this country yet.');
    }

    public function shippingFor(string $country): Money
    {
        $plan = $this->plans->current();
        $market = $this->find($country);
        if ($country === 'US') {
            return $plan->shippingFor(true);
        }

        return $market?->shipping_cents !== null ? Money::cents($market->shipping_cents) : $plan->shippingFor(false);
    }

    public function chargesSalesTax(string $country): bool
    {
        return strtoupper($country) === 'US' || $this->find($country)?->tax_mode === Market::SALES_TAX;
    }

    public function payoutsAvailable(?string $country, string $provider): bool
    {
        if ($country === null || strtoupper($country) === 'US') {
            return true;
        }
        $market = $this->find($country);

        return $market !== null && in_array($provider, $market->payout_providers, true);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function save(string $country, array $input, User $actor): Market
    {
        $country = strtoupper($country);
        if (CountryCatalog::get($country) === null) {
            throw new InvalidArgumentException('Unknown country.');
        }
        $market = $this->find($country) ?? new Market(['country' => $country, 'status' => Market::CLOSED, 'payout_providers' => [], 'checklist' => []]);

        $checklist = [];
        foreach (array_keys(Market::CHECKLIST) as $item) {
            $checklist[$item] = (bool) (is_array($input['checklist'] ?? null) ? ($input['checklist'][$item] ?? false) : false);
        }
        $terms = ['en' => '', 'es' => ''];
        foreach (['en', 'es'] as $l) {
            $value = is_array($input['terms'] ?? null) ? ($input['terms'][$l] ?? '') : '';
            $terms[$l] = mb_substr(trim(is_string($value) ? $value : ''), 0, 4000);
        }
        $oldTerms = $market->terms ?? ['en' => '', 'es' => ''];
        $shipping = $input['shipping_cents'] ?? null;

        $market->fill([
            'shipping_cents' => $country === 'US' || $shipping === null || $shipping === '' ? null : max(0, min(100_000, (int) $shipping)),
            'tax_mode' => $country === 'US' ? Market::SALES_TAX : (($input['tax_mode'] ?? '') === Market::SALES_TAX ? Market::SALES_TAX : Market::DUTIES_NOTICE),
            'payout_providers' => array_values(array_intersect(['paymenture', 'payquicker'], is_array($input['payout_providers'] ?? null) ? $input['payout_providers'] : [])),
            'checklist' => $checklist,
            'terms' => $terms['en'] === '' && $terms['es'] === '' ? null : $terms,
            'notes' => mb_substr(trim(is_string($input['notes'] ?? null) ? $input['notes'] : ''), 0, 2000) ?: null,
        ]);
        if ($market->terms !== null && $market->terms != $oldTerms) {
            $market->terms_version = now()->format('Y-m-d.His');
        }
        $market->save();
        $this->audit->record('markets.updated', $market, 'Country settings saved: '.$country, ['checklist' => $checklist, 'tax_mode' => $market->tax_mode, 'payouts' => $market->payout_providers], $actor);

        return $market;
    }

    /** Opens a country; tells its waiting list. Returns how many people were told. */
    public function open(string $country, string $reason, User $actor): int
    {
        $market = $this->find($country) ?? throw new InvalidArgumentException('Save the country\'s settings first.');
        if (CountryCatalog::isSanctioned($market->country)) {
            throw new InvalidArgumentException('This country is under US sanctions and cannot be opened.');
        }
        if (! $market->checklistComplete()) {
            throw new InvalidArgumentException('Complete every checklist item before opening.');
        }
        if ($market->payout_providers === []) {
            throw new InvalidArgumentException('Choose at least one payout provider that works in this country.');
        }

        $market->forceFill(['status' => Market::OPEN, 'opened_at' => now()])->save();
        $this->audit->record('markets.opened', $market, $reason, [], $actor);

        $told = 0;
        foreach (DB::table('market_waitlist')->where('country', $market->country)->get() as $row) {
            $sponsor = $row->sponsor_id === null ? null : Member::query()->find((int) $row->sponsor_id);
            $joinUrl = $sponsor !== null && $sponsor->canSponsor() ? url('/'.$sponsor->linkSlug()) : route('join');
            Notification::route('mail', (string) $row->email)->notify((new MarketOpened((string) $row->name, CountryCatalog::name($market->country, (string) $row->locale), (string) $row->locale, $joinUrl))->afterCommit());
            $told++;
        }
        // The list was only kept to send this one message.
        DB::table('market_waitlist')->where('country', $market->country)->delete();

        return $told;
    }

    public function close(string $country, string $reason, User $actor): void
    {
        $market = $this->find($country) ?? throw new InvalidArgumentException('Unknown country.');
        if ($market->country === 'US') {
            throw new InvalidArgumentException('The United States cannot be closed.');
        }
        $market->forceFill(['status' => Market::CLOSED])->save();
        $this->audit->record('markets.closed', $market, $reason, ['members_here' => Member::query()->where('country', $market->country)->count()], $actor);
    }

    /** Someone in a closed country asks to hear when it opens. */
    public function joinWaitlist(string $country, string $name, string $email, string $locale, ?Member $sponsor): void
    {
        $country = strtoupper($country);
        if (CountryCatalog::get($country) === null || CountryCatalog::isSanctioned($country) || $this->isOpen($country)) {
            throw new InvalidArgumentException('Choose a country from the list.');
        }
        DB::table('market_waitlist')->updateOrInsert(
            ['country' => $country, 'email' => mb_strtolower(trim($email))],
            ['name' => mb_substr(trim($name), 0, 120), 'locale' => in_array($locale, ['en', 'es'], true) ? $locale : 'en', 'sponsor_id' => $sponsor?->id, 'created_at' => now()],
        );
    }
}
