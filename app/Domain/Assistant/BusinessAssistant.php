<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

use App\Domain\Admin\Capability;
use App\Domain\Commerce\Fulfilment;
use App\Domain\Commerce\Order;
use App\Domain\Commerce\Subscription;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\Members\Member;
use App\Domain\Risk\RiskCase;
use App\Domain\Shopify\ShopifyOrder;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Clock\PlatformClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A27 · Business assistant for staff. Answers questions about the business from the same live figures as
 * the admin screens, only for the areas the staff member's role may see, and always links to the screen.
 * Read-only: it never changes anything. Every question is recorded in the audit log.
 */
final class BusinessAssistant
{
    /**
     * Topics: words that point to them, the capability needed, and how to answer.
     *
     * @var array<string, array{capability: Capability, words: list<string>}>
     */
    private const TOPICS = [
        'joins' => ['capability' => Capability::ViewMembers, 'words' => ['join', 'joined', 'sign up', 'signed up', 'signups', 'sign-ups', 'new member', 'new members', 'enrol', 'recruit', 'registr', 'se unieron', 'nuevos miembros']],
        'top_sponsors' => ['capability' => Capability::ViewMembers, 'words' => ['top sponsor', 'best sponsor', 'top enroll', 'top recruit', 'most new', 'leaderboard', 'top 10', 'top ten', 'who brought', 'who sponsored the most']],
        'members' => ['capability' => Capability::ViewMembers, 'words' => ['how many members', 'member count', 'active', 'dormant', 'pending', 'forfeit', 'cancelled', 'status', 'total members', 'miembros activos']],
        'restarts' => ['capability' => Capability::ViewMembers, 'words' => ['restart', 'losing their place', 'lose their place', 'deadline', 'about to lose', 'at risk of losing']],
        'sales' => ['capability' => Capability::ViewOrders, 'words' => ['sales', 'sold', 'revenue', 'books orders', 'book orders', 'orders', 'clothing', 'shopify', 'ventas', 'pedidos']],
        'problems' => ['capability' => Capability::ViewOrders, 'words' => ['stuck', 'problem', 'failed', 'lulu', 'print', 'declined', 'retry', 'retrying', 'past due', 'tax failed', 'without a member', 'unlinked', 'attention', 'issues', 'wrong']],
        'commissions' => ['capability' => Capability::ViewLedger, 'words' => ['commission', 'commissions', 'earned', 'deflation', 'paid to members', 'comisiones']],
        'owed' => ['capability' => Capability::ViewLedger, 'words' => ['owe', 'owed', 'hold', '13-day', '13 day', 'held', 'released', 'balance', 'negative', 'liability', 'release', 'payout', 'payouts', 'escrow']],
        'risk' => ['capability' => Capability::ReviewRisk, 'words' => ['fraud', 'risk', 'abuse', 'suspicious', 'case', 'cases']],
        'system' => ['capability' => Capability::ViewIntegrations, 'words' => ['failed jobs', 'queue', 'integration', 'integrations', 'system health', 'errors', 'down']],
    ];

    /** How-to answers: [words, title, steps, screen url, capability]. */
    private const HOWTO = [
        ['refund', 'Refund an order', 'Open Refunds & clawbacks, find the order, choose full or partial, and give a reason. Commissions on it are reversed automatically.', '/admin/refunds', Capability::RefundOrders],
        ['move', 'Move a member in the tree', 'Only the Owner can move members. Open the member in Members, choose Move, and give the reason; it is audited.', '/admin/members', Capability::MoveMembers],
        ['override', 'Set a member override', 'Open Member overrides, pick the member and the rule to override, and set dates and a reason.', '/admin/overrides', Capability::SetOverrides],
        ['comp plan', 'Change the comp plan', 'Open Comp plan settings, try the change in the simulator first, then save a new version with a start date.', '/admin/comp-plan', Capability::ChangeCompPlan],
        ['staff', 'Invite staff or change roles', 'Open Staff roles, invite by email, and choose a role. They set a password and sign in with an SMS code.', '/admin/staff', Capability::ManageStaff],
        ['key', 'Add provider keys (NMI, Avalara, Lulu, Shopify, Twilio, email)', 'Open Integrations health, choose the provider, follow the steps to get the keys, save and test them in Sandbox, then Go live.', '/admin/integrations', Capability::ManageIntegrations],
        ['twilio', 'Turn on real SMS codes', 'Add the Twilio keys in Integrations health (or the TWILIO_* deploy secrets) and switch it live. Test mode (code 123456) ends.', '/admin/integrations', Capability::ManageIntegrations],
        ['kyc', 'Approve KYC and tax forms', 'Open KYC & retail logs, review the documents, and approve or reject with a reason.', '/admin/kyc', Capability::ReviewKyc],
        ['privacy', 'Handle a privacy request', 'Open Privacy requests, check the identity, then complete, deny, or extend within the legal deadline.', '/admin/privacy', Capability::ManagePrivacy],
        ['disclosure', 'Publish the Income Disclosure Statement', 'Open Income disclosure, build this year\'s figures, have counsel approve the wording, then publish.', '/admin/income-disclosure', Capability::ManageDisclosure],
        ['website', 'Edit the website or write a blog post', 'Open Website & blog, edit a page with blocks (drag to reorder) or write a post, preview, then publish.', '/admin/website', Capability::ManageWebsite],
        ['page', 'Add a page to the website', 'Open Website & blog → New page, add blocks, choose the menu, then publish.', '/admin/website', Capability::ManageWebsite],
        ['country', 'Open a new country', 'Open Countries, check the duties notice and currency, then open it. Waiting-list people are told by email.', '/admin/countries', Capability::ManageMarkets],
        ['announcement', 'Send an announcement', 'Open Communications → Announcements, write it, choose who gets it, and schedule or send.', '/admin/comms', Capability::ManageComms],
        ['course', 'Publish a training course', 'Open Academy, create the course and lessons, then publish.', '/admin/academy', Capability::ManageAcademy],
        ['payout', 'Send payouts', 'Open Escrow & payouts, check the released balances, fund the batch, and send it to the payout provider.', '/admin/payouts', Capability::ManagePayouts],
        ['help article', 'Write a help article', 'Open Help center, add an article in English and Spanish, link a screen, and publish.', '/admin/help', Capability::ManageHelp],
    ];

    /** Questions about what members will or could earn are never answered with a figure. */
    private const EARNINGS = ['how much can', 'how much could', 'how much will', 'average income', 'typical income', 'earning potential', 'earn per month', 'make per month'];

    public function __construct(private readonly PlatformClock $clock, private readonly AuditLogger $audit) {}

    /**
     * @return array{answer: string, facts: list<array{label: string, value: string}>, links: list<array{label: string, url: string}>, suggestions: list<string>}
     */
    public function ask(User $staff, string $question): array
    {
        $question = trim(mb_substr($question, 0, 300));
        $this->audit->record('assistant.asked', 'business_assistant', 'Question to the business assistant', ['question' => $question], $staff);

        $text = ' '.mb_strtolower(preg_replace('/[^\p{L}\p{N}\s\-]/u', ' ', $question) ?? '').' ';
        [$from, $label] = $this->period($text);

        foreach (self::EARNINGS as $phrase) {
            if (str_contains($text, $phrase)) {
                return $this->reply(
                    'Earnings are never predicted. The Income Disclosure Statement shows what members actually earned; use it whenever someone asks.',
                    [],
                    [['label' => 'Income disclosure', 'url' => '/admin/income-disclosure']],
                );
            }
        }

        $topics = [];
        $denied = [];
        foreach (self::TOPICS as $topic => $spec) {
            foreach ($spec['words'] as $word) {
                if (str_contains($text, ' '.$word) || str_contains($text, $word.' ')) {
                    $staff->hasCapability($spec['capability']) ? $topics[$topic] = true : $denied[$topic] = true;
                    break;
                }
            }
        }

        $howto = [];
        if (preg_match('/\b(how|where|como|donde|can i|steps|way to)\b/u', $text) === 1 || $topics === []) {
            foreach (self::HOWTO as [$word, $title, $steps, $url, $capability]) {
                if (str_contains($text, $word) && $staff->hasCapability($capability)) {
                    $howto[] = [$title, $steps, $url];
                }
            }
        }

        if ($howto !== [] && preg_match('/\b(how|where|como|donde|steps)\b/u', $text) === 1) {
            [$title, $steps, $url] = $howto[0];

            return $this->reply("{$title}: {$steps}", [], [['label' => 'Open the screen', 'url' => $url]]);
        }

        if ($topics === []) {
            if ($denied !== []) {
                return $this->reply('Your staff role does not include that area. Ask the Owner if you need access.', [], []);
            }
            if ($howto !== []) {
                [$title, $steps, $url] = $howto[0];

                return $this->reply("{$title}: {$steps}", [], [['label' => 'Open the screen', 'url' => $url]]);
            }

            return $this->reply('I can answer questions about members, joins, sales, commissions, money owed, problems, and risk, or tell you where to do something. Try one of these:', [], [], $this->suggestions($staff));
        }

        $facts = [];
        $links = [];
        $lines = [];
        foreach (array_keys(array_slice($topics, 0, 3, true)) as $topic) {
            [$line, $f, $l] = match ($topic) {
                'joins' => $this->joins($from, $label),
                'top_sponsors' => $this->topSponsors($from, $label),
                'members' => $this->members(),
                'restarts' => $this->restarts(),
                'sales' => $this->sales($from, $label),
                'problems' => $this->problems(),
                'commissions' => $this->commissions($from, $label),
                'owed' => $this->owed(),
                'risk' => $this->risk(),
                default => $this->system(),
            };
            $lines[] = $line;
            array_push($facts, ...$f);
            array_push($links, ...$l);
        }

        return $this->reply(implode(' ', $lines), $facts, array_values(array_unique($links, SORT_REGULAR)));
    }

    /** @return list<string> */
    public function suggestions(User $staff): array
    {
        $all = [
            [Capability::ViewMembers, 'How many members joined this week?'],
            [Capability::ViewMembers, 'Top sponsors this month'],
            [Capability::ViewOrders, 'Sales today'],
            [Capability::ViewOrders, 'Any orders stuck or failing?'],
            [Capability::ViewLedger, 'What do we owe members?'],
            [Capability::ViewLedger, 'Commissions this month'],
            [Capability::ReviewRisk, 'Open fraud cases'],
            [Capability::ViewMembers, 'Who is about to lose their place?'],
            [Capability::RefundOrders, 'How do I refund an order?'],
            [Capability::ManageWebsite, 'How do I add a page to the website?'],
        ];

        return array_values(array_map(fn (array $s): string => $s[1], array_filter($all, fn (array $s): bool => $staff->hasCapability($s[0]))));
    }

    // ---- answers ------------------------------------------------------------------------------

    /** @return array{0: string, 1: list<array{label: string, value: string}>, 2: list<array{label: string, url: string}>} */
    private function joins(CarbonImmutable $from, string $label): array
    {
        $n = Member::query()->where('joined_at', '>=', $from)->count();
        $active = Member::query()->where('joined_at', '>=', $from)->where('status', Member::STATUS_ACTIVE)->count();

        return [
            "{$n} ".($n === 1 ? 'member' : 'members')." joined {$label}; {$active} of them are active.",
            [['label' => "Joined {$label}", 'value' => (string) $n], ['label' => 'Of them active', 'value' => (string) $active]],
            [['label' => 'Members', 'url' => '/admin/members']],
        ];
    }

    /** @return array{0: string, 1: list<array{label: string, value: string}>, 2: list<array{label: string, url: string}>} */
    private function topSponsors(CarbonImmutable $from, string $label): array
    {
        $rows = DB::table('members')->where('joined_at', '>=', $from)->whereNotNull('sponsor_id')
            ->selectRaw('sponsor_id, COUNT(*) as n')->groupBy('sponsor_id')->orderByDesc('n')->limit(10)->get()
            ->map(fn (object $r): array => ['sponsor' => (int) ($r->sponsor_id ?? 0), 'n' => (int) ($r->n ?? 0)])->values()->all();
        $names = Member::query()->with('user:id,name')->whereIn('id', array_column($rows, 'sponsor'))->get()->keyBy('id');

        $facts = [];
        foreach ($rows as $r) {
            $facts[] = ['label' => ($names->get($r['sponsor'])?->user->name ?? 'Member').' · ID '.$r['sponsor'], 'value' => $r['n'].' new'];
        }

        return [
            $facts === [] ? "Nobody sponsored a new member {$label}." : 'Top sponsors by new members '.$label.':',
            $facts,
            [['label' => 'Genealogy', 'url' => '/admin/genealogy']],
        ];
    }

    /** @return array{0: string, 1: list<array{label: string, value: string}>, 2: list<array{label: string, url: string}>} */
    private function members(): array
    {
        $by = DB::table('members')->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n): int => (int) $n);
        $total = (int) $by->sum();

        return [
            "There are {$total} members: {$by->get('active', 0)} active, {$by->get('dormant', 0)} dormant and {$by->get('pending', 0)} pending.",
            array_values($by->map(fn (int $n, string $status): array => ['label' => ucfirst($status), 'value' => (string) $n])->all()),
            [['label' => 'Members', 'url' => '/admin/members']],
        ];
    }

    /** @return array{0: string, 1: list<array{label: string, value: string}>, 2: list<array{label: string, url: string}>} */
    private function restarts(): array
    {
        $soon = Member::query()->where('status', Member::STATUS_DORMANT)->where('restart_deadline', '<=', $this->clock->today()->addDays(7)->toDateString())->count();
        $dormant = Member::query()->where('status', Member::STATUS_DORMANT)->count();

        return [
            "{$soon} dormant ".($soon === 1 ? 'member reaches' : 'members reach').' their restart deadline in the next 7 days (of '.$dormant.' dormant). Their sponsors see them in Team follow-ups.',
            [['label' => 'Restart deadline within 7 days', 'value' => (string) $soon], ['label' => 'Dormant', 'value' => (string) $dormant]],
            [['label' => 'Members', 'url' => '/admin/members']],
        ];
    }

    /** @return array{0: string, 1: list<array{label: string, value: string}>, 2: list<array{label: string, url: string}>} */
    private function sales(CarbonImmutable $from, string $label): array
    {
        $books = Order::query()->where('status', Order::STATUS_PAID)->where('books_quantity', '>', 0)->where('paid_at', '>=', $from);
        $count = (clone $books)->count();
        $booksCents = (int) (clone $books)->sum('subtotal_cents');
        $clothingCents = (int) ShopifyOrder::query()->where('status', ShopifyOrder::PAID)->where('ordered_at', '>=', $from)->sum('volume_cents');

        return [
            "Sales {$label}: {$count} Books ".($count === 1 ? 'order' : 'orders').' ('.self::money($booksCents).') and '.self::money($clothingCents).' of clothing.',
            [['label' => 'Books orders', 'value' => (string) $count], ['label' => 'Books sales', 'value' => self::money($booksCents)], ['label' => 'Clothing sales', 'value' => self::money($clothingCents)]],
            [['label' => 'Books orders', 'url' => '/admin/books-orders'], ['label' => 'Clothing orders', 'url' => '/admin/shopify-orders']],
        ];
    }

    /** @return array{0: string, 1: list<array{label: string, value: string}>, 2: list<array{label: string, url: string}>} */
    private function problems(): array
    {
        $items = [
            ['Print problems at Lulu', Fulfilment::query()->where('status', Fulfilment::PROBLEM)->count(), '/admin/books-orders'],
            ['Auto-ship payments retrying', Subscription::query()->where('status', Subscription::PAST_DUE)->count(), '/admin/books-orders'],
            ['Sales tax not recorded', Order::query()->where('tax_status', 'failed')->count(), '/admin/tax'],
            ['Clothing orders without a member', ShopifyOrder::query()->whereNull('credited_member_id')->where('status', ShopifyOrder::PAID)->count(), '/admin/shopify-orders'],
        ];
        $open = array_values(array_filter($items, fn (array $i): bool => $i[1] > 0));

        return [
            $open === [] ? 'No order problems right now.' : 'These need attention:',
            array_map(fn (array $i): array => ['label' => $i[0], 'value' => (string) $i[1]], $items),
            array_values(array_unique(array_map(fn (array $i): array => ['label' => 'Open '.mb_strtolower($i[0]), 'url' => $i[2]], $open), SORT_REGULAR)),
        ];
    }

    /** @return array{0: string, 1: list<array{label: string, value: string}>, 2: list<array{label: string, url: string}>} */
    private function commissions(CarbonImmutable $from, string $label): array
    {
        $net = (int) CommissionEntry::query()->whereIn('kind', ['books', 'clothing', 'reversal'])->where('earned_at', '>=', $from)->sum('net_cents');
        $kept = (int) CommissionEntry::query()->whereIn('kind', ['books', 'clothing'])->where('earned_at', '>=', $from)->sum(DB::raw('gross_cents - net_cents'));

        return [
            'Commissions earned '.$label.': '.self::money($net).' after refunds; deflation kept '.self::money($kept).'.',
            [['label' => "Commissions {$label}", 'value' => self::money($net)], ['label' => 'Kept by deflation', 'value' => self::money($kept)]],
            [['label' => 'Commission ledger', 'url' => '/admin/ledger']],
        ];
    }

    /** @return array{0: string, 1: list<array{label: string, value: string}>, 2: list<array{label: string, url: string}>} */
    private function owed(): array
    {
        $now = CarbonImmutable::now();
        $held = (int) CommissionEntry::query()->where('release_at', '>', $now)->sum('net_cents');
        $released = (int) CommissionEntry::query()->where('release_at', '<=', $now)->sum('net_cents');
        $week = (int) CommissionEntry::query()->where('release_at', '>', $now)->where('release_at', '<=', $now->addDays(7))->sum('net_cents');

        return [
            'Members are owed '.self::money($held + $released).': '.self::money($held).' still in the 13-day hold and '.self::money($released).' released and not yet paid out. '.self::money($week).' is released in the next 7 days.',
            [['label' => 'In the 13-day hold', 'value' => self::money($held)], ['label' => 'Released, not paid out', 'value' => self::money($released)], ['label' => 'Released in next 7 days', 'value' => self::money($week)]],
            [['label' => 'Escrow & payouts', 'url' => '/admin/payouts']],
        ];
    }

    /** @return array{0: string, 1: list<array{label: string, value: string}>, 2: list<array{label: string, url: string}>} */
    private function risk(): array
    {
        $open = RiskCase::query()->where('status', RiskCase::OPEN)->count();

        return [
            $open === 0 ? 'No open fraud or abuse cases.' : "{$open} fraud or abuse ".($open === 1 ? 'case is' : 'cases are').' waiting for a decision.',
            [['label' => 'Open cases', 'value' => (string) $open]],
            [['label' => 'Risk review', 'url' => '/admin/risk']],
        ];
    }

    /** @return array{0: string, 1: list<array{label: string, value: string}>, 2: list<array{label: string, url: string}>} */
    private function system(): array
    {
        $failed = DB::table('failed_jobs')->count();

        return [
            $failed === 0 ? 'No failed background jobs.' : "{$failed} background ".($failed === 1 ? 'job has' : 'jobs have').' failed. Check the provider in Integrations health.',
            [['label' => 'Failed background jobs', 'value' => (string) $failed]],
            [['label' => 'Integrations health', 'url' => '/admin/integrations']],
        ];
    }

    // ---- helpers ------------------------------------------------------------------------------

    /** @return array{0: CarbonImmutable, 1: string} start (UTC) and words for the period asked about; a week by default. */
    private function period(string $text): array
    {
        $today = $this->clock->local(CarbonImmutable::now())->startOfDay();

        return match (true) {
            str_contains($text, ' today') || str_contains($text, ' hoy') => [$today->utc(), 'today'],
            str_contains($text, 'yesterday') => [$today->subDay()->utc(), 'since yesterday'],
            str_contains($text, 'this month') || str_contains($text, 'month') || str_contains($text, 'mes') => [$today->startOfMonth()->utc(), 'this month'],
            str_contains($text, '30 days') => [$today->subDays(29)->utc(), 'in the last 30 days'],
            str_contains($text, 'this year') || str_contains($text, 'year') => [$today->startOfYear()->utc(), 'this year'],
            default => [$today->subDays(6)->utc(), 'in the last 7 days'],
        };
    }

    private static function money(int $cents): string
    {
        return Money::cents($cents)->format();
    }

    /**
     * @param  list<array{label: string, value: string}>  $facts
     * @param  list<array{label: string, url: string}>  $links
     * @param  list<string>  $suggestions
     * @return array{answer: string, facts: list<array{label: string, value: string}>, links: list<array{label: string, url: string}>, suggestions: list<string>}
     */
    private function reply(string $answer, array $facts, array $links, array $suggestions = []): array
    {
        return ['answer' => $answer, 'facts' => $facts, 'links' => $links, 'suggestions' => $suggestions];
    }
}
