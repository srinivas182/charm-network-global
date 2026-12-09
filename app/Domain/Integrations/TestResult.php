<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

final readonly class TestResult
{
    public function __construct(public bool $passed, public string $message) {}

    public static function ok(string $message): self
    {
        return new self(true, $message);
    }

    public static function failed(string $message): self
    {
        return new self(false, $message);
    }
}
