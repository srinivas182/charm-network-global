<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

/**
 * One value CNG enters for a provider, with a tip saying exactly where to find it.
 */
final readonly class Field
{
    public function __construct(
        public string $key,
        public string $label,
        public string $tip,
        public bool $secret = false,
        public bool $required = true,
        public string $placeholder = '',
        public ?string $default = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'tip' => $this->tip,
            'secret' => $this->secret,
            'required' => $this->required,
            'placeholder' => $this->placeholder,
            'default' => $this->default,
        ];
    }
}
