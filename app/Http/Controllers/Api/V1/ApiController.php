<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Api\ApiKey;
use App\Domain\Api\ApiResources;
use App\Domain\Api\ApiScope;
use App\Domain\Api\ApiSpec;
use App\Domain\Commerce\Order;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\Comms\Event;
use App\Domain\Cycles\MemberCycle;
use App\Domain\Members\Member;
use App\Domain\Payouts\Payout;
use App\Http\Middleware\AuthenticateApiKey;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * API v1, read-only. Lists are ordered by id and paged with ?after=<last id>&limit=<1-200>;
 * the response says "next_after" while there is more. Filters are optional.
 */
final class ApiController
{
    public function me(Request $request): JsonResponse
    {
        $key = $request->attributes->get('api_key');
        abort_unless($key instanceof ApiKey, 401);

        return response()->json(['data' => ['name' => $key->name, 'scopes' => $key->scopes, 'expires_at' => $key->expires_at?->utc()->format('Y-m-d\TH:i:s\Z'), 'version' => 'v1']]);
    }

    public function members(Request $request): JsonResponse
    {
        $query = Member::query()->with('user:id,name,email,phone_e164,locale,anonymized_at');
        if (is_string($s = $request->query('status'))) {
            $query->where('status', $s);
        }
        if (($since = $this->time($request, 'updated_since')) instanceof JsonResponse) {
            return $since;
        }
        if ($since !== null) {
            $query->where('updated_at', '>=', $since);
        }
        if (is_numeric($sp = $request->query('sponsor_id'))) {
            $query->where('sponsor_id', (int) $sp);
        }
        $contact = $this->contact($request);

        return $this->page($request, $query, fn (Member $m): array => ApiResources::member($m, $contact));
    }

    public function member(Request $request, int $id): JsonResponse
    {
        $member = Member::query()->find($id);

        return $member === null ? AuthenticateApiKey::error(404, 'not_found', 'No member with that ID.') : response()->json(['data' => ApiResources::member($member, $this->contact($request))]);
    }

    public function orders(Request $request): JsonResponse
    {
        $query = Order::query()->where('books_quantity', '>', 0);

        return $this->filtered($request, $query, 'created_at', fn (Order $o): array => ApiResources::order($o), ['status']);
    }

    public function commissions(Request $request): JsonResponse
    {
        return $this->filtered($request, CommissionEntry::query(), 'earned_at', fn (CommissionEntry $e): array => ApiResources::commission($e), ['kind']);
    }

    public function cycles(Request $request): JsonResponse
    {
        return $this->filtered($request, MemberCycle::query(), 'starts_on', fn (MemberCycle $c): array => ApiResources::cycle($c), []);
    }

    public function payouts(Request $request): JsonResponse
    {
        return $this->filtered($request, Payout::query(), 'created_at', fn (Payout $p): array => ApiResources::payout($p), ['status']);
    }

    public function events(Request $request): JsonResponse
    {
        $query = Event::query()->whereIn('status', [Event::PUBLISHED, Event::CANCELLED]);

        return $this->filtered($request, $query, 'starts_at', fn (Event $e): array => ApiResources::event($e), ['status'], memberColumn: 'host_member_id');
    }

    public function spec(): JsonResponse
    {
        return response()->json(ApiSpec::openApi());
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  callable(TModel): array<string, mixed>  $map
     * @param  list<string>  $equals
     */
    private function filtered(Request $request, Builder $query, string $timeColumn, callable $map, array $equals, string $memberColumn = 'member_id'): JsonResponse
    {
        if (is_numeric($m = $request->query('member_id'))) {
            $query->where($memberColumn, (int) $m);
        }
        foreach ($equals as $column) {
            if (is_string($v = $request->query($column))) {
                $query->where($column, $v);
            }
        }
        if (($since = $this->time($request, 'since')) instanceof JsonResponse) {
            return $since;
        }
        if ($since !== null) {
            $query->where($timeColumn, '>=', $since);
        }

        return $this->page($request, $query, $map);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  callable(TModel): array<string, mixed>  $map
     */
    private function page(Request $request, Builder $query, callable $map): JsonResponse
    {
        $limit = max(1, min(200, (int) ($request->query('limit', '100'))));
        $after = max(0, (int) $request->query('after', '0'));
        $rows = $query->where($query->getModel()->getQualifiedKeyName(), '>', $after)->orderBy($query->getModel()->getQualifiedKeyName())->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);
        $data = [];
        foreach ($rows as $row) {
            $data[] = $map($row);
        }
        $last = $rows->last();

        return response()->json(['data' => $data, 'next_after' => $more && $last !== null ? $last->getKey() : null]);
    }

    private function time(Request $request, string $name): CarbonImmutable|JsonResponse|null
    {
        $value = $request->query($name);
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            return AuthenticateApiKey::error(422, 'invalid_parameter', '"'.$name.'" must be an ISO 8601 date or time, e.g. 2027-03-01T00:00:00Z.');
        }
    }

    private function contact(Request $request): bool
    {
        $key = $request->attributes->get('api_key');

        return $key instanceof ApiKey && $key->allows(ApiScope::Contact);
    }
}
