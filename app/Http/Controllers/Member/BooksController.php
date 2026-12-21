<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Commerce\Address;
use App\Domain\Commerce\Autoship;
use App\Domain\Commerce\AutoshipTerms;
use App\Domain\Commerce\BooksCheckout;
use App\Domain\Commerce\CardDetails;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\Pricing;
use App\Domain\Commerce\PurchaseAttestation;
use App\Domain\Commerce\Subscription;
use App\Domain\CompPlan\CompPlanRepository;
use App\Domain\Integrations\IntegrationNotConfigured;
use App\Domain\Payments\PaymentGateways;
use App\Domain\Tax\TaxUnavailable;
use App\Http\Auth\StepUpCode;
use App\Http\Presenters\MemberStatusPresenter;
use App\Http\Rules\ShipTo;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * D6 · Books and auto-ship: buy a one-time package (or restart from dormancy), manage
 * the monthly auto-ship, and track every book to the door.
 */
final class BooksController
{
    use CurrentMember;

    public function __construct(private readonly Autoship $autoship) {}

    public function index(Request $request, MemberStatusPresenter $status, CompPlanRepository $plans): Response
    {
        $member = $this->member($request);
        $subscription = $member->subscription;
        $lastAddress = $subscription->ship_to ?? Order::query()->where('member_id', $member->id)->whereNotNull('ship_to')->latest('id')->value('ship_to');

        return Inertia::render('books', [
            'me' => $status->present($member),
            'prices' => $plans->current()->publicPrices(),
            'card' => $member->defaultPaymentMethod()?->label(),
            'address' => is_string($lastAddress) ? json_decode($lastAddress, true) : $lastAddress,
            'payment' => app(PaymentGateways::class)->clientConfig(),
            'checkoutKey' => (string) Str::uuid(),
            'autoshipTerms' => app(AutoshipTerms::class)->toArray(),
            'dateWindow' => $subscription !== null && $subscription->status === Subscription::ACTIVE ? array_map(fn (CarbonImmutable $d): string => $d->toDateString(), $this->autoship->dateWindow($subscription)) : null,
            'openChange' => $request->query('change') === 'card',
            'orders' => Order::query()->with('fulfilment')->where('member_id', $member->id)->where('books_quantity', '>', 0)->latest('id')->limit(24)->get()
                ->map(fn (Order $o): array => [
                    'reference' => $o->reference,
                    'date' => $o->created_at?->toIso8601String(),
                    'source' => $o->source,
                    'totalCents' => $o->total_cents,
                    'status' => $o->status,
                    'print' => $o->fulfilment?->status,
                    'tracking' => $o->fulfilment?->tracking_url,
                ])->all(),
        ]);
    }

    public function quote(Request $request, Pricing $pricing): JsonResponse
    {
        $member = $this->member($request);
        $data = $request->validate(ShipTo::rules($request->input('ship_to.country'), $member));

        try {
            return response()->json(['quote' => $pricing->booksOnly(Address::fromArray($data['ship_to']), (string) $member->id)->toArray()]);
        } catch (TaxUnavailable $e) {
            throw ValidationException::withMessages(['ship_to.postal_code' => $e->getMessage()]);
        }
    }

    public function buy(Request $request, BooksCheckout $checkout): RedirectResponse
    {
        $member = $this->member($request);
        $data = $request->validate(ShipTo::rules($request->input('ship_to.country'), $member) + [
            'checkout_key' => ['required', 'uuid'],
            'use_saved_card' => ['required', 'boolean'],
            'autoship' => ['required', 'boolean'],
        ] + ($member->subscription?->isOn() ? [] : AutoshipTerms::consentRule()) + PurchaseAttestation::rule() + ($request->boolean('use_saved_card') ? [] : CardDetails::rules()), [
            'autoship_terms.accepted_if' => 'Please tick the box to agree to the auto-ship terms, or untick auto-ship.',
        ] + PurchaseAttestation::messages());

        $address = Address::fromArray($data['ship_to']);
        $card = $data['use_saved_card'] ? null : CardDetails::fromArray($data['card']);
        $wasDormant = $member->isDormant();

        try {
            if ($data['autoship']) {
                $method = $card === null ? $member->defaultPaymentMethod() : null;

                if ($card !== null) {
                    $saved = $this->autoship->changeCard($member, $card, $address, (string) Str::uuid());
                    if (! $saved->approved()) {
                        throw ValidationException::withMessages(['card' => $saved->memberMessage()]);
                    }
                    $method = $member->defaultPaymentMethod();
                }

                if ($method === null) {
                    throw ValidationException::withMessages(['card' => 'Add a card first.']);
                }

                $result = $this->autoship->turnOn($member, $address, $method, (string) $data['checkout_key']);
            } else {
                [, $result] = $checkout->buy($member, $address, $card, (string) $data['checkout_key']);
            }
        } catch (TaxUnavailable|IntegrationNotConfigured $e) {
            throw ValidationException::withMessages(['card' => $e->getMessage()]);
        }

        if (! $result->approved()) {
            throw ValidationException::withMessages(['card' => $result->memberMessage()]);
        }

        PurchaseAttestation::record((string) $data['checkout_key']);

        return redirect()->route('member.books')->with('status', match (true) {
            $wasDormant => 'Welcome back! You are active again and your place in the tree is kept.',
            (bool) $data['autoship'] => 'Auto-ship is on. '.($result->message === 'SUCCESS' ? 'Your book is on its way to print.' : $result->message.'.'),
            default => 'Thank you! Your Books Package is paid and on its way to print.',
        });
    }

    public function changeCard(Request $request): RedirectResponse
    {
        $member = $this->member($request);
        $data = $request->validate(CardDetails::rules() + ShipTo::rules($request->input('ship_to.country'), $member));
        $result = $this->autoship->changeCard($member, CardDetails::fromArray($data['card']), Address::fromArray($data['ship_to']), (string) Str::uuid());

        if (! $result->approved()) {
            throw ValidationException::withMessages(['card' => $result->memberMessage()]);
        }

        return back()->with('status', 'Card saved.'.($member->subscription?->status === Subscription::ACTIVE && $result->transactionId !== null ? ' This month\'s auto-ship was charged and your book is on its way.' : ''));
    }

    public function changeAddress(Request $request): RedirectResponse
    {
        $subscription = $this->subscription($request);
        $data = $request->validate(ShipTo::rules($request->input('ship_to.country'), $this->member($request)));
        $this->autoship->changeAddress($subscription, Address::fromArray($data['ship_to']));

        return back()->with('status', 'Address saved. The next book goes there.');
    }

    public function skip(Request $request): RedirectResponse
    {
        try {
            $next = $this->autoship->skipNext($this->subscription($request));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['autoship' => $e->getMessage()]);
        }

        return back()->with('status', 'Skipped. The next auto-ship is on '.$next->toFormattedDateString().'. Remember: you need a Books purchase in every cycle to stay active.');
    }

    public function changeDate(Request $request): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'date']]);

        try {
            $this->autoship->changeDate($this->subscription($request), CarbonImmutable::parse((string) $data['date']));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['date' => $e->getMessage()]);
        }

        return back()->with('status', 'Auto-ship date changed.');
    }

    public function cancel(Request $request, StepUpCode $stepUp): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12'], 'reason' => ['nullable', 'string', 'max:500']]);
        $stepUp->verify($this->user($request), $data['code']);
        $this->autoship->cancel($this->subscription($request), (string) ($data['reason'] ?? 'Cancelled by member'));

        return back()->with('status', 'Auto-ship cancelled. Clothing commissions have stopped. Buy a one-time Books Package in each cycle to stay active.');
    }

    private function subscription(Request $request): Subscription
    {
        $subscription = $this->member($request)->subscription;

        if ($subscription === null || $subscription->status === Subscription::CANCELLED) {
            throw ValidationException::withMessages(['autoship' => 'Auto-ship is not on.']);
        }

        return $subscription;
    }
}
