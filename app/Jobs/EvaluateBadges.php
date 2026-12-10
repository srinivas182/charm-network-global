<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Members\Member;
use App\Domain\Recognition\Recognition;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Checks one member for new badges after something worth celebrating happened. */
final class EvaluateBadges implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $uniqueFor = 60;

    public function __construct(public readonly int $memberId) {}

    public function uniqueId(): string
    {
        return (string) $this->memberId;
    }

    public function handle(Recognition $recognition): void
    {
        $member = Member::query()->find($this->memberId);
        if ($member !== null) {
            $recognition->evaluate($member);
            // A course finished by someone can earn their sponsor the "Helping hand" badge.
            if ($member->sponsor_id !== null && ($sponsor = Member::query()->find($member->sponsor_id)) !== null && ! $sponsor->isRoot()) {
                $recognition->evaluate($sponsor);
            }
        }
    }
}
