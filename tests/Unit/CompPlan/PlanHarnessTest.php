<?php

/*
| Plan-testing harness (Sprint 0 recommendation 1).
| Every worked example from the client's checklist v30 runs here against the
| plan settings, so any change to the plan or the calculators that breaks an
| agreed number fails CI before it can ship.
*/

use App\Domain\Commissions\Calculators\ClothingMatchCalculator;
use App\Domain\Commissions\Calculators\DeflationCalculator;
use App\Support\Money\Money;

describe('Books Package (checklist 3.1b)', function () {
    it('pays the five levels', function (int $level, string $amount) {
        expect(v30Plan()->booksAmountForLevel($level)->toDecimal())->toBe($amount);
    })->with([[1, '133.33'], [2, '13.33'], [3, '3.33'], [4, '1.33'], [5, '1.33']]);

    it('pays $152.65 in total on a $199.99 package', function () {
        $total = collect(range(1, 5))->reduce(fn (Money $sum, int $l) => $sum->plus(v30Plan()->booksAmountForLevel($l)), Money::zero());

        expect($total->toDecimal())->toBe('152.65')
            ->and(v30Plan()->booksPrice()->toDecimal())->toBe('199.99');
    });

    it('refuses levels outside 1-5', fn () => v30Plan()->booksAmountForLevel(6))->throws(InvalidArgumentException::class);
});

describe('Clothing ranks (checklist 3.2b)', function () {
    it('maps cycle spend to the CP bracket', function (string $spend, ?int $rank) {
        expect(v30Plan()->clothingRankForSpend(Money::of($spend)))->toBe($rank);
    })->with([
        ['0.00', null],
        ['99.99', null],
        ['100.00', 1],
        ['199.99', 1],
        ['300.00', 3],
        ['640.00', 6],
        ['899.99', 8],
        ['1333.32', 12],
        ['1333.33', 13],
        ['25000.00', 13],
    ]);
});

describe('Lesser-of-two matching (checklist 3.2c)', function () {
    beforeEach(fn () => $this->calc = new ClothingMatchCalculator(v30Plan()));

    it('Scenario A: upline CP8, Level 1 buyer CP3 → $30.00', function () {
        expect($this->calc->amount(1, uplineRank: 8, buyerRank: 3)->toDecimal())->toBe('30.00');
    });

    it('Scenario B: upline CP1, Level 1 buyer CP11 → $10.00', function () {
        expect($this->calc->amount(1, uplineRank: 1, buyerRank: 11)->toDecimal())->toBe('10.00');
    });

    it('Scenario C: both CP6 → $60 / $12 / $10 / $8 / $6', function () {
        $amounts = array_map(fn (int $l) => $this->calc->amount($l, 6, 6)->toDecimal(), range(1, 5));

        expect($amounts)->toBe(['60.00', '12.00', '10.00', '8.00', '6.00']);
    });

    it('Scenario D: either side unqualified → $0.00', function (?int $upline, ?int $buyer, bool $uq, bool $bq) {
        expect($this->calc->amount(1, $upline, $buyer, $uq, $bq)->isZero())->toBeTrue();
    })->with([
        'upline has no auto-ship' => [6, 6, false, true],
        'buyer has no auto-ship' => [6, 6, true, false],
        'upline has $0.00 clothing' => [null, 6, true, true],
        'buyer has no rank' => [6, null, true, true],
    ]);

    it('explains the rule for the ledger', function () {
        expect($this->calc->ruleText(uplineRank: 6, buyerRank: 3))->toBe('CP3 vs CP6 → CP3');
    });
});

describe('Deflation, Levels 2-5 (checklist 4.2b benchmarks)', function () {
    beforeEach(fn () => $this->deflation = new DeflationCalculator(v30Plan()));

    it('Test A: $10,000 Lower Levels → $9,166.66', function () {
        expect($this->deflation->net(Money::zero(), Money::of('10000'))->toDecimal())->toBe('9166.66');
    });

    it('Test B: $30,000 Lower Levels → $15,208.32', function () {
        $parts = $this->deflation->split(Money::zero(), Money::of('30000'));

        expect(array_map(fn ($p) => $p['net']->toDecimal(), $parts))->toBe(['8333.33', '4166.66', '2083.33', '625.00'])
            ->and($this->deflation->net(Money::zero(), Money::of('30000'))->toDecimal())->toBe('15208.32');
    });

    it('Test C: $10,000 Level 1 + $10,000 Lower Levels → $19,166.66 (Level 1 never deflated)', function () {
        $level1 = Money::of('10000');
        $lower = $this->deflation->net(Money::zero(), Money::of('10000'));

        expect($level1->plus($lower)->toDecimal())->toBe('19166.66')
            ->and(v30Plan()->deflatedLevels())->toBe([2, 3, 4, 5]);
    });

    it('splits a commission that crosses a bracket boundary to the cent', function () {
        // $8,300 already earned; a new $100 commission: $33.33 at 100% + $66.67 at 50% ($33.335 → $33.33).
        $parts = $this->deflation->split(Money::of('8300'), Money::of('100'));

        expect(array_map(fn ($p) => [$p['bracket'], $p['gross']->toDecimal(), $p['net']->toDecimal()], $parts))
            ->toBe([[1, '33.33', '33.33'], [2, '66.67', '33.33']]);
    });

    it('gives the same total whether earned in one transaction or many', function () {
        $one = $this->deflation->net(Money::zero(), Money::of('20000'));

        $earned = Money::zero();
        $paid = Money::zero();
        foreach (array_fill(0, 4, Money::of('5000')) as $commission) {
            $paid = $paid->plus($this->deflation->net($earned, $commission));
            $earned = $earned->plus($commission);
        }

        // Split rounding can differ by at most one cent per bracket boundary crossed.
        expect(abs($one->cents - $paid->cents))->toBeLessThanOrEqual(3);
    });

    it('keeps halving indefinitely without overflowing', function () {
        expect($this->deflation->net(Money::of('900000000'), Money::of('100000'))->isZero())->toBeTrue();
    });
});
