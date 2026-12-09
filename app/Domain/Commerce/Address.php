<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

/**
 * A shipping address, stored as JSON on orders and subscriptions (a snapshot, so a
 * later change never rewrites where an old order went).
 */
final readonly class Address
{
    public function __construct(
        public string $name,
        public string $line1,
        public string $line2,
        public string $city,
        public string $region,
        public string $postalCode,
        public string $country,
        public string $phone = '',
    ) {}

    /** @return array<string, list<string>> */
    public static function rules(string $prefix = 'ship_to.'): array
    {
        return [
            $prefix.'name' => ['required', 'string', 'max:120'],
            $prefix.'line1' => ['required', 'string', 'max:120'],
            $prefix.'line2' => ['nullable', 'string', 'max:120'],
            $prefix.'city' => ['required', 'string', 'max:80'],
            $prefix.'region' => ['required', 'string', 'max:40'],
            $prefix.'postal_code' => ['required', 'string', 'max:20'],
            $prefix.'country' => ['required', 'string', 'size:2'],
            $prefix.'phone' => ['nullable', 'string', 'max:25'],
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $s = static fn (string $key): string => trim((string) ($data[$key] ?? ''));

        return new self($s('name'), $s('line1'), $s('line2'), $s('city'), strtoupper($s('region')), $s('postal_code'), strtoupper($s('country')), $s('phone'));
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'line1' => $this->line1,
            'line2' => $this->line2,
            'city' => $this->city,
            'region' => $this->region,
            'postal_code' => $this->postalCode,
            'country' => $this->country,
            'phone' => $this->phone,
        ];
    }

    public function isUnitedStates(): bool
    {
        return $this->country === 'US';
    }

    public function firstName(): string
    {
        return explode(' ', $this->name, 2)[0];
    }

    public function lastName(): string
    {
        return explode(' ', $this->name, 2)[1] ?? '';
    }

    public function oneLine(): string
    {
        return implode(', ', array_filter([$this->line1, $this->line2, $this->city, trim($this->region.' '.$this->postalCode), $this->country]));
    }
}
