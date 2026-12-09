<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

enum Mode: string
{
    case Sandbox = 'sandbox';
    case Live = 'live';
}
