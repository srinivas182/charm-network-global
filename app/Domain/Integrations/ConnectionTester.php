<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

/**
 * Checks a set of keys against the provider without changing anything there.
 */
interface ConnectionTester
{
    public function test(IntegrationConfig $config): TestResult;
}
