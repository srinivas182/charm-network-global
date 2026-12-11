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
        /** @var array<string, string> value => label, for a choice instead of a text box */
        public array $options = [],
        /** A regular expression the value must match, to catch a key pasted into the wrong box. */
        public ?string $pattern = null,
        /** Shown when the value does not match the pattern. */
        public string $patternHint = '',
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
            'options' => $this->options === [] ? null : $this->options,
        ];
    }
}
