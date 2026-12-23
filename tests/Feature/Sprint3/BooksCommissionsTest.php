<?php

use App\Domain\Commerce\Order;
use App\Domain\Commissions\CommissionEngine;
use App\Domain\Commissions\CommissionEntry;
use App\Domain\Members\Member;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    installPlatform();
    Notification::fake();
});

function lastBooksOrder(Member $member): Order
{
    return Order::query()->where('member_id', $member->id)->latest('id')->firstOrFail();
}

it('pays Books commissions on five levels in real time: $133.33, $13.33, $3.33, $1.33, $1.33', function () {
    [$l5, $l4, $l3, $l2, $l1] = sponsorLine(5);
    $buyer = activeMember($l1);
    $order = lastBooksOrder($buyer);

    expect(paidBy('books_order', $order->id))->toBe([$l1->id => 13333, $l2->id => 1333, $l3->id => 333, $l4->id => 133, $l5->id => 133]);

    $entry = CommissionEntry::query()->where(['source_type' => 'books_order', 'source_id' => $order->id, 'member_id' => $l1->id])->firstOrFail();
    expect($entry->release_at->equalTo($order->paid_at->addDays(13)))->toBeTrue()
        ->and($entry->plan_version)->toBe('v30')
        ->and($entry->bucket)->toBe('L1')
        ->and($entry->rule_detail)->toBe('Books · Level 1 · $133.33')
        ->and(array_sum(paidBy('books_order', $order->id)))->toBe(15265);
});

it('stops at root 3333: CNG keeps levels above the top member', function () {
    [$top, $l1] = sponsorLine(2);
    $order = lastBooksOrder(activeMember($l1));

    expect(paidBy('books_order', $order->id))->toBe([$l1->id => 13333, $top->id => 1333]);
});

it('rolls a dormant upline\'s level up to the next qualifying upline and explains it (QA-23: $0.00 to a dormant member)', function () {
    $line = sponsorLine(6);
    [$a, $b, $c, $d, $e, $f] = $line;
    $d->forceFill(['status' => Member::STATUS_DORMANT])->save();
    $order = lastBooksOrder(activeMember($f));

    expect(paidBy('books_order', $order->id))->toBe([$f->id => 13333, $e->id => 1333, $c->id => 333, $b->id => 133, $a->id => 133]);

    $skip = CommissionEntry::query()->where(['source_type' => 'books_order', 'source_id' => $order->id, 'member_id' => $d->id])->firstOrFail();
    expect($skip->kind)->toBe('skipped')->and($skip->net_cents)->toBe(0)
        ->and($skip->rule_detail)->toBe("{$d->id} dormant → rolled up to the next qualifying upline");
});

it('lets CNG keep a dormant upline\'s level when the plan rule says so', function () {
    [$a, $b, $c, $d] = sponsorLine(4);
    $c->forceFill(['status' => Member::STATUS_DORMANT])->save();
    setPlanRules(['books_unqualified_upline' => 'company']);
    $order = lastBooksOrder(activeMember($d));

    expect(paidBy('books_order', $order->id))->toBe([$d->id => 13333, $b->id => 333, $a->id => 133]);
});

it('applies the forfeited-position rule: roll up, or stop at the forfeited member (root)', function () {
    [$a, $b, $c] = sponsorLine(3);
    $b->forceFill(['status' => Member::STATUS_FORFEITED])->save();

    expect(paidBy('books_order', lastBooksOrder(activeMember($c))->id))->toBe([$c->id => 13333, $a->id => 1333]);

    setPlanRules(['forfeited_downline' => 'root']);
    expect(paidBy('books_order', lastBooksOrder(activeMember($c))->id))->toBe([$c->id => 13333]);
});

it('pays nothing from a dormant member\'s restart purchase unless the plan rule says it pays (QA-23)', function () {
    [$sponsor, $member] = sponsorLine(2);
    $member->forceFill(['status' => Member::STATUS_DORMANT, 'restart_deadline' => now()->addDays(10)->toDateString()])->save();
    $this->actingAs($member->user)->post('/books/buy', ['ship_to' => shipToUs(), 'checkout_key' => (string) Str::uuid(), 'use_saved_card' => true, 'autoship' => false, 'certify_retail_customer' => true]);

    $restart = lastBooksOrder($member);
    expect($member->fresh()->status)->toBe(Member::STATUS_ACTIVE)
        ->and(paidBy('books_order', $restart->id))->toBe([])
        ->and(DB::table('commission_runs')->where(['source_type' => 'books_order', 'source_id' => $restart->id])->value('outcome'))->toBe('restart_not_paid');

    setPlanRules(['restart_purchase_pays' => true]);
    $member->forceFill(['status' => Member::STATUS_DORMANT])->save();
    $this->post('/books/buy', ['ship_to' => shipToUs(), 'checkout_key' => (string) Str::uuid(), 'use_saved_card' => true, 'autoship' => false, 'certify_retail_customer' => true]);

    expect(paidBy('books_order', lastBooksOrder($member)->id))->toBe([$sponsor->id => 13333]);
});

it('posts each order exactly once, and the ledger can never be edited or deleted', function () {
    [$sponsor, $buyer] = sponsorLine(2);
    $order = lastBooksOrder($buyer);
    $before = CommissionEntry::query()->count();

    app(CommissionEngine::class)->postBooks($order);
    expect(CommissionEntry::query()->count())->toBe($before);

    $entry = CommissionEntry::query()->firstOrFail();
    expect(fn () => $entry->forceFill(['net_cents' => 1])->save())->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class);
});

it('deflates Levels 2–5 within the beneficiary\'s cycle, splitting at the bracket boundary; Level 1 never deflates', function () {
    [$top, $mid, $l1] = sponsorLine(3);
    $cycle = $top->openCycle();

    // $top has already earned $8,333.30 at Levels 2–5 this cycle ($13.33 of it from $l1 joining), and $50,000 at Level 1.
    foreach ([['L2_5', 833330 - 1333, 2], ['L1', 5000000, 1]] as [$bucket, $cents, $level]) {
        CommissionEntry::create(['member_id' => $top->id, 'kind' => 'books', 'level' => $level, 'bucket' => $bucket, 'rule_code' => 'seed', 'rule_detail' => 'seed', 'gross_cents' => $cents, 'net_cents' => $cents, 'member_cycle_id' => $cycle->id, 'plan_version' => 'v30', 'earned_at' => now(), 'release_at' => now()->addDays(13)]);
    }

    $order = lastBooksOrder(activeMember($l1));
    $entry = CommissionEntry::query()->where(['source_type' => 'books_order', 'source_id' => $order->id, 'member_id' => $top->id])->firstOrFail();

    // Level 3 = $3.33: $0.03 at 100% + $3.30 at 50% ($1.65) = $1.68.
    expect($entry->level)->toBe(3)
        ->and($entry->gross_cents)->toBe(333)
        ->and($entry->net_cents)->toBe(168)
        ->and($entry->rule_detail)->toEndWith('deflation bracket 1 · 100% + bracket 2 · 50%');

    // Level 1 for $l1 is never deflated.
    expect(paidBy('books_order', $order->id)[$l1->id])->toBe(13333);
});
