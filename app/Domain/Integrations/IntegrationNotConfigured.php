<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

use RuntimeException;

final class IntegrationNotConfigured extends RuntimeException
{
    public static function for(Provider $provider): self
    {
        return new self("{$provider->label()} is not set up yet. An administrator can add the keys under Integrations.");
    }
}
