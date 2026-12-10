<?php

declare(strict_types=1);

namespace App\Domain\Comms;

use App\Domain\Members\Member;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/** Who a broadcast reaches: personal enrollees, the team (5 levels), or everyone (CNG only), narrowed by a segment. */
final class Audience
{
    public const SCOPES = ['directs', 'team', 'all'];

    public const SEGMENTS = ['any', 'active', 'new'];

    /** @return Builder<Member> */
    public static function query(?Member $sender, string $scope, string $segment): Builder
    {
        if (! in_array($scope, self::SCOPES, true) || ! in_array($segment, self::SEGMENTS, true)) {
            throw new InvalidArgumentException('Choose who should receive the message.');
        }
        if ($sender !== null && $scope === 'all') {
            throw new InvalidArgumentException('Members can only message their own team.');
        }

        $q = Member::query()->whereNotIn('status', [Member::STATUS_CANCELLED, Member::STATUS_FORFEITED]);
        if ($sender === null) {
            $q->whereNotNull('sponsor_id'); // everyone but the company's own account
        } elseif ($scope === 'directs') {
            $q->where('sponsor_id', $sender->id);
        } else {
            $q->whereIn('id', fn ($c) => $c->select('descendant_id')->from('genealogy_closure')->where('ancestor_id', $sender->id)->whereBetween('depth', [1, 5]));
        }

        return match ($segment) {
            'active' => $q->where('status', Member::STATUS_ACTIVE),
            'new' => $q->where('joined_at', '>=', now()->subDays(30)),
            default => $q,
        };
    }
}
