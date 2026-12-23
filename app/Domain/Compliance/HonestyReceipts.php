<?php

declare(strict_types=1);

namespace App\Domain\Compliance;

use App\Domain\Members\Member;
use App\Domain\Risk\RiskCase;
use App\Domain\Risk\RiskScanner;
use App\Models\User;
use App\Notifications\RetailReceipt;
use App\Notifications\RetailReceiptReminder;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Sprint 25c · Honesty Receipt (verified end-user retail sale).
 *
 * The member records a sale with the customer's name and email and certifies it. The customer
 * gets a receipt email asking "Did you make this purchase?": Yes verifies the sale, No opens a
 * compliance case on A17. Members get a reminder on the 1st when last month has no receipt, and
 * urgent reminders 7, 3 and 1 days before month end until this month has one.
 */
final class HonestyReceipts
{
    /** Wording from CNG's change request of 21 Dec 2026. */
    public const CERTIFICATION = 'I certify under penalty of commission clawback and account termination that the information above is true and accurate, that the buyer is a genuine retail end user outside the distributor network, and that I did not pay for, subsidize, circumvent, or fabricate this transaction for the purpose of collecting or qualifying for compensation under FTC guidelines.';

    public const VERSION = '2026-12-21';

    /** Days the customer has to answer before the receipt is marked unconfirmed. */
    public const ANSWER_DAYS = 30;

    /** Days before month end that urgent reminders go out. */
    public const URGENT_DAYS = [7, 3, 1];

    public function __construct(private readonly PlatformClock $clock) {}

    /**
     * @param  array{sold_on: string, customer_name: string, customer_email: string, product: string, quantity: int, amount: string, payment_method: string}  $data
     */
    public function record(Member $member, array $data, ?string $ip): RetailSale
    {
        $email = mb_strtolower(trim($data['customer_email']));

        // "Outside the distributor network": no member or staff account may be the customer.
        if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
            throw new InvalidArgumentException(__('This email belongs to a Charm Network Global account. Honesty Receipts are only for retail customers outside the network.'));
        }

        $token = Str::random(48);

        $sale = DB::transaction(fn (): RetailSale => RetailSale::create([
            'member_id' => $member->id,
            'sold_on' => $data['sold_on'],
            'customer_name' => trim($data['customer_name']),
            'customer_email' => $email,
            'product' => $data['product'],
            'quantity' => $data['quantity'],
            'items' => self::describe($data['product'], $data['quantity']),
            'amount_cents' => Money::of($data['amount'])->cents,
            'payment_method' => $data['payment_method'],
            'certified_at' => now(),
            'certification_version' => self::VERSION,
            'certified_ip' => $ip,
            'receipt_status' => RetailSale::AWAITING,
            'receipt_token_hash' => hash('sha256', $token),
            'receipt_sent_at' => now(),
        ]));

        $member->loadMissing('user');
        Notification::route('mail', [$email => $sale->customer_name])
            ->notify((new RetailReceipt($sale->id, $token, $member->user->name))->locale($member->user->preferredLocale()));

        return $sale;
    }

    /** The sale behind a receipt link, while it can still be answered. */
    public function find(string $token): ?RetailSale
    {
        if (preg_match('/^[A-Za-z0-9]{48}$/', $token) !== 1) {
            return null;
        }

        return RetailSale::query()->with('member.user:id,name')->where('receipt_token_hash', hash('sha256', $token))->first();
    }

    /** True when the link may still be answered. */
    public function answerable(RetailSale $sale): bool
    {
        return $sale->receipt_status === RetailSale::AWAITING
            && $sale->receipt_sent_at !== null && $sale->receipt_sent_at->greaterThan(now()->subDays(self::ANSWER_DAYS));
    }

    /** The customer's answer. Returns the new status, or null when the link can no longer be used. */
    public function answer(string $token, bool $madeIt): ?string
    {
        return DB::transaction(function () use ($token, $madeIt): ?string {
            $sale = $this->find($token);
            if ($sale === null) {
                return null;
            }
            $sale = RetailSale::query()->lockForUpdate()->findOrFail($sale->id);
            if (! $this->answerable($sale)) {
                return null;
            }

            $status = $madeIt ? RetailSale::VERIFIED : RetailSale::DISPUTED;
            $sale->forceFill(['receipt_status' => $status, 'receipt_answered_at' => now()])->save();

            if (! $madeIt) {
                app(RiskScanner::class)->flag('retail_disputed', 'sale:'.$sale->id, [$sale->member_id],
                    'The customer said they did not make the retail sale recorded on '.$sale->sold_on->toDateString(),
                    ['sale' => $sale->id, 'sold_on' => $sale->sold_on->toDateString(), 'customer_email' => RiskScanner::maskEmail((string) $sale->customer_email),
                        'product' => $sale->items, 'amount' => Money::cents($sale->amount_cents)->format()]);
            }

            return $status;
        });
    }

    /** Receipts nobody answered within 30 days become "unconfirmed". */
    public function expireUnanswered(): int
    {
        return RetailSale::query()->where('receipt_status', RetailSale::AWAITING)
            ->where('receipt_sent_at', '<', now()->subDays(self::ANSWER_DAYS))
            ->update(['receipt_status' => RetailSale::UNCONFIRMED]);
    }

    /**
     * Counts for one member and month.
     *
     * @return array{recorded: int, verified: int, awaiting: int, disputed: int, unconfirmed: int}
     */
    public function month(int $memberId, string $month): array
    {
        $counts = DB::table('retail_sales')->where('member_id', $memberId)->where('sold_on', 'like', $month.'%')->whereNotNull('certified_at')
            ->selectRaw('receipt_status, count(*) as n')->groupBy('receipt_status')->pluck('n', 'receipt_status')->map(fn ($n): int => (int) $n);

        $get = fn (string $s): int => $counts->get($s, 0);

        return ['recorded' => $counts->sum(), 'verified' => $get(RetailSale::VERIFIED), 'awaiting' => $get(RetailSale::AWAITING),
            'disputed' => $get(RetailSale::DISPUTED), 'unconfirmed' => $get(RetailSale::UNCONFIRMED)];
    }

    /**
     * Monthly and urgent reminders for members with no Honesty Receipt. Each reminder goes once
     * per member, month and kind. Returns how many were sent.
     */
    public function remind(?CarbonImmutable $today = null): int
    {
        $today ??= $this->clock->today();
        $sent = 0;

        if ($today->day === 1) {
            $last = $today->subMonth()->format('Y-m');
            $sent += $this->send($last, 'monthly', $today);
        }

        $daysLeft = (int) $today->diffInDays($today->endOfMonth()->startOfDay()) + 1;
        if (in_array($daysLeft, self::URGENT_DAYS, true)) {
            $sent += $this->send($today->format('Y-m'), 'urgent_'.$daysLeft, $today, $daysLeft);
        }

        return $sent;
    }

    private function send(string $month, string $kind, CarbonImmutable $today, ?int $daysLeft = null): int
    {
        $sent = 0;

        Member::query()->with('user')->where('status', Member::STATUS_ACTIVE)->whereNotNull('sponsor_id')
            ->whereDoesntHave('retailSales', fn ($q) => $q->where('sold_on', 'like', $month.'%')->whereNotNull('certified_at')->where('receipt_status', '!=', RetailSale::DISPUTED))
            ->whereNotExists(fn ($q) => $q->from('retail_receipt_reminders')->whereColumn('retail_receipt_reminders.member_id', 'members.id')->where('month', $month)->where('kind', $kind))
            ->chunkById(200, function ($members) use ($month, $kind, $daysLeft, &$sent): void {
                foreach ($members as $member) {
                    /** @var Member $member */
                    DB::table('retail_receipt_reminders')->insertOrIgnore(['member_id' => $member->id, 'month' => $month, 'kind' => $kind, 'sent_at' => now()]);
                    $member->user->notify(new RetailReceiptReminder($month, $daysLeft));
                    $sent++;
                }
            });

        return $sent;
    }

    public static function describe(string $product, int $quantity): string
    {
        return $quantity.' × '.($product === 'book' ? 'Book' : 'Clothing (Billy Isaac)');
    }

    /** For risk evidence and A11: ids of open cases about disputed receipts. */
    public static function openDisputes(int $memberId): int
    {
        return RiskCase::query()->where('rule', 'retail_disputed')->where('status', RiskCase::OPEN)
            ->whereHas('members', fn ($q) => $q->where('members.id', $memberId))->count();
    }
}
