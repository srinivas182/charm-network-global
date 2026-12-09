<?php

use App\Domain\CompPlan\CompPlanValidator;

function v30Settings(): array
{
    return require __DIR__.'/../../../database/data/comp_plan_v30.php';
}

it('accepts the v30 plan', function () {
    CompPlanValidator::assertValid(v30Settings());
})->throwsNoExceptions();

it('rejects a gap between clothing brackets', function () {
    $s = v30Settings();
    $s['clothing']['brackets'][3]['min_cents'] += 100;

    CompPlanValidator::assertValid($s);
})->throws(InvalidArgumentException::class, 'must start 1 cent after');

it('rejects a missing level amount', function () {
    $s = v30Settings();
    array_pop($s['books']['level_cents']);

    CompPlanValidator::assertValid($s);
})->throws(InvalidArgumentException::class, 'exactly 5 amounts');

it('rejects negative or non-integer amounts', function () {
    $s = v30Settings();
    $s['books']['level_cents'][0] = 133.33;

    CompPlanValidator::assertValid($s);
})->throws(InvalidArgumentException::class, 'integer cents');

it('rejects an open-ended bracket that is not the top one', function () {
    $s = v30Settings();
    $s['clothing']['brackets'][5]['max_cents'] = null;

    CompPlanValidator::assertValid($s);
})->throws(InvalidArgumentException::class);
