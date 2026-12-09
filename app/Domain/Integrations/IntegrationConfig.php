<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

/**
 * The keys in use for one provider: the active mode with every required value present.
 */
final readonly class IntegrationConfig
{
    /** @param array<string, string> $values */
    public function __construct(public Provider $provider, public Mode $mode, private array $values) {}

    public function get(string $key, string $default = ''): string
    {
        $value = $this->values[$key] ?? '';

        return $value === '' ? $default : $value;
    }

    public function isLive(): bool
    {
        return $this->mode === Mode::Live;
    }

    /** @return array<string, string> */
    public function all(): array
    {
        return $this->values;
    }
}
