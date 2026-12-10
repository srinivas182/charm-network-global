<?php

/*
| Architecture rules (ADR-0001). These keep the codebase maintainable as four
| developers work in parallel: thin controllers, business logic in app/Domain,
| shared building blocks in app/Support, and no debugging leftovers.
*/

arch('no debugging calls are left in the code')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('domain code does not depend on HTTP')
    ->expect('App\Domain')
    ->not->toUse(['App\Http', 'Illuminate\Http\Request', 'Inertia']);

arch('support building blocks do not depend on the business domain')
    ->expect('App\Support')
    ->not->toUse('App\Domain');

arch('calculators are final and named as calculators')
    ->expect('App\Domain\Commissions\Calculators')
    ->toBeFinal()
    ->toHaveSuffix('Calculator');

arch('money is never handled as floats in the domain')
    ->expect('App\Domain')
    ->not->toUse(['floatval', 'round', 'number_format']);

arch()->preset()->security();

arch('recognition never reads commissions or money (no income in celebrations)')
    ->expect('App\Domain\Recognition')
    ->not->toUse(['App\Domain\Commissions', 'App\Domain\Payouts', 'App\Support\Money']);
