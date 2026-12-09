<?php

use App\Domain\CompPlan\CompPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/** The client's v30 plan, loaded straight from the seed file (no database needed). */
function v30Plan(): CompPlan
{
    return new CompPlan('v30', require __DIR__.'/../database/data/comp_plan_v30.php');
}
