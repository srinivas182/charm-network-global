<?php

declare(strict_types=1);

namespace App\Domain\Api;

use App\Domain\Commerce\Order;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\Comms\Event;
use App\Domain\Cycles\MemberCycle;
use App\Domain\Members\Member;
use App\Domain\Payouts\Payout;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The shape of each record in API v1 and in webhook payloads. Fields are only ever added in v1,
 * never renamed or removed. Money is integer cents in US dollars. Times are ISO 8601 in UTC.
 * Never included: card details, tax numbers, ID images, passwords, meeting links.
 */
final class ApiResources
{
    /** @return array<string, mixed> */
    public static function member(Member $m, bool $contact): array
    {
        $m->loadMissing('user:id,name,email,phone_e164,locale,anonymized_at');
        $out = [
            'id' => $m->id,
            'username' => $m->username,
            'name' => $m->user->name,
            'sponsor_id' => $m->sponsor_id,
            'status' => $m->status,
            'annual_plan' => $m->annual_plan,
            'language' => $m->user->locale,
            'link' => url('/'.$m->linkSlug()),
            'joined_at' => self::time($m->joined_at),
            'activated_at' => self::time($m->activated_at),
            'dormant_at' => self::time($m->dormant_at),
            'restart_deadline' => $m->restart_deadline?->toDateString(),
            'updated_at' => self::time($m->updated_at),
        ];
        if ($contact) {
            $out['email'] = $m->user->anonymized_at === null ? $m->user->email : null;
            $out['mobile'] = $m->user->anonymized_at === null ? $m->user->phone_e164 : null;
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public static function order(Order $o): array
    {
        return [
            'id' => $o->id,
            'reference' => $o->reference,
            'member_id' => $o->member_id,
            'source' => $o->source,
            'status' => $o->status,
            'books_quantity' => (int) $o->books_quantity,
            'subtotal_cents' => (int) $o->subtotal_cents,
            'shipping_cents' => (int) $o->shipping_cents,
            'tax_cents' => (int) $o->tax_cents,
            'total_cents' => (int) $o->total_cents,
            'currency' => $o->currency ?? 'USD',
            'paid_at' => self::time($o->paid_at),
            'refunded_at' => self::time($o->refunded_at),
            'created_at' => self::time($o->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function commission(CommissionEntry $e): array
    {
        return [
            'id' => $e->id,
            'member_id' => $e->member_id,
            'kind' => $e->kind,
            'level' => $e->level,
            'source_ref' => $e->source_ref,
            'buyer_member_id' => $e->buyer_member_id,
            'rule' => $e->rule_detail,
            'gross_cents' => (int) $e->gross_cents,
            'net_cents' => (int) $e->net_cents,
            'plan_version' => $e->plan_version,
            'reverses_id' => $e->reverses_id,
            'earned_at' => self::time($e->earned_at),
            'release_at' => self::time($e->release_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function cycle(MemberCycle $c): array
    {
        return [
            'id' => $c->id,
            'member_id' => $c->member_id,
            'number' => (int) $c->number,
            'starts_on' => $c->starts_on->toDateString(),
            'ends_on' => $c->ends_on->toDateString(),
            'has_books' => $c->books_order_id !== null,
            'clothing_cents' => (int) $c->clothing_cents,
            'cp_rank' => $c->cp_rank,
            'closed_at' => self::time($c->closed_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function payout(Payout $p): array
    {
        return [
            'id' => $p->id,
            'batch_id' => $p->payout_batch_id,
            'member_id' => $p->member_id,
            'amount_cents' => (int) $p->amount_cents,
            'status' => $p->status,
            'created_at' => self::time($p->created_at),
            'updated_at' => self::time($p->updated_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function event(Event $e): array
    {
        return [
            'id' => $e->id,
            'title' => $e->title,
            'description' => $e->description,
            'kind' => $e->kind,
            'language' => $e->language,
            'host_member_id' => $e->host_member_id,
            'by_cng' => $e->host_member_id === null,
            'starts_at' => self::time($e->starts_at),
            'minutes' => (int) $e->minutes,
            'capacity' => $e->capacity,
            'status' => $e->status,
            'has_replay' => $e->replay_url !== null,
        ];
    }

    private static function time(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface ? CarbonImmutable::instance($value)->utc()->format('Y-m-d\TH:i:s\Z') : null;
    }
}
