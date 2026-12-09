<?php

use App\Support\Money\Money;

it('parses decimal strings without floats', function (string $input, int $cents) {
    expect(Money::of($input)->cents)->toBe($cents);
})->with([
    ['199.99', 19999],
    ['8333.33', 833333],
    ['$1,333.33', 133333],
    ['-30.00', -3000],
    ['0.5', 50],
    ['20', 2000],
]);

it('rejects invalid amounts', function (string $input) {
    Money::of($input);
})->throws(InvalidArgumentException::class)->with(['1.999', 'abc', '', '1.2.3']);

it('rounds fractions down to the cent', function () {
    expect(Money::of('1666.67')->times(1, 2)->cents)->toBe(83333)   // $833.335 → $833.33
        ->and(Money::of('5000.01')->times(1, 8)->cents)->toBe(62500) // $625.00125 → $625.00
        ->and(Money::cents(1)->times(1, 2)->cents)->toBe(0);
});

it('does arithmetic and comparisons', function () {
    $a = Money::of('133.33');
    $b = Money::of('13.33');

    expect($a->plus($b)->toDecimal())->toBe('146.66')
        ->and($b->minus($a)->toDecimal())->toBe('-120.00')
        ->and($a->greaterThan($b))->toBeTrue()
        ->and($a->min($b)->equals($b))->toBeTrue()
        ->and(Money::zero()->isZero())->toBeTrue()
        ->and($a->negate()->isNegative())->toBeTrue();
});

it('formats for display', function () {
    expect(Money::of('1234.5')->format())->toBe('$1,234.50')
        ->and(Money::of('-30')->format())->toBe('−$30.00')
        ->and(Money::cents(5)->toDecimal())->toBe('0.05')
        ->and(json_encode(Money::cents(19999)))->toBe('{"cents":19999,"formatted":"$199.99"}');
});
