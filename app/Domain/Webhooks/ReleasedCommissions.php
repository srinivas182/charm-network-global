<?php

declare(strict_types=1);

namespace App\Domain\Webhooks;

use App\Domain\Commissions\CommissionEntry;
use App\Domain\Members\Member;
use App\Domain\Settings\PlatformSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * commission.released: commissions reach the wallet when their 13-day hold ends, which is a moment
 * in time rather than an action. Every few minutes this sends one event per member for what was
 * released since the last run.
 */
final class ReleasedCommissions
{
    public function __construct(private readonly Webhooks $webhooks) {}

    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $setting = PlatformSetting::query()->find('webhooks.released_until');
        $value = $setting?->value;
        $from = is_array($value) && is_string($value['at'] ?? null) ? CarbonImmutable::parse($value['at']) : $now;
        PlatformSetting::query()->updateOrCreate(['key' => 'webhooks.released_until'], ['value' => ['at' => $now->toIso8601String()]]);

        if (! $from->lessThan($now) || ! WebhookEndpoint::query()->where('active', true)->get()->contains(fn (WebhookEndpoint $e): bool => in_array(WebhookEvent::CommissionReleased->value, $e->events, true))) {
            return 0;
        }

        $sent = 0;
        $rows = DB::table('commission_entries')->where('release_at', '>', $from)->where('release_at', '<=', $now)
            ->whereIn('kind', [CommissionEntry::BOOKS, CommissionEntry::CLOTHING])->where('net_cents', '>', 0)
            ->groupBy('member_id')->select('member_id', DB::raw('SUM(net_cents) as cents'), DB::raw('COUNT(*) as lines'))->get();

        foreach ($rows as $row) {
            $member = Member::query()->find((int) $row->member_id);
            if ($member !== null) {
                $this->webhooks->emit(WebhookEvent::CommissionReleased, ['amount_cents' => (int) $row->cents, 'lines' => (int) $row->lines, 'released_until' => $now->utc()->format('Y-m-d\TH:i:s\Z')], $member);
                $sent++;
            }
        }

        return $sent;
    }
}
