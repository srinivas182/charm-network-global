<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Immutable money amount stored as integer cents (ADR-0002).
 *
 * Floats are never used for money. Fractions are always rounded DOWN to the
 * cent (towards zero for positive amounts), which is the rule that reproduces
 * the client's deflation benchmarks (e.g. 50% of $1,666.67 = $833.33).
 */
final class Money implements JsonSerializable, Stringable
{
    private function __construct(public readonly int $cents) {}

    public static function cents(int $cents): self
    {
        return new self($cents);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    /**
     * Parse a decimal string such as "199.99", "-30.00" or "8333.33".
     * Accepts at most two decimal places; never goes through floats.
     */
    public static function of(string $amount): self
    {
        $amount = str_replace([',', '$', ' '], '', trim($amount));

        if (preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $amount, $m) !== 1) {
            throw new InvalidArgumentException("Invalid money amount [{$amount}].");
        }

        $cents = ((int) $m[2]) * 100 + (int) str_pad($m[3] ?? '0', 2, '0');

        return new self($m[1] === '-' ? -$cents : $cents);
    }

    public function plus(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    public function minus(self $other): self
    {
        return new self($this->cents - $other->cents);
    }

    public function negate(): self
    {
        return new self(-$this->cents);
    }

    /**
     * Multiply by the fraction $numerator / $denominator, rounding down to the cent
     * (towards zero), e.g. ->times(1, 2) for 50%, ->times(1, 8) for 12.5%.
     */
    public function times(int $numerator, int $denominator = 1): self
    {
        if ($denominator <= 0 || $numerator < 0) {
            throw new InvalidArgumentException('Fraction must be non-negative with a positive denominator.');
        }

        return new self(intdiv($this->cents * $numerator, $denominator));
    }

    public function min(self $other): self
    {
        return $this->cents <= $other->cents ? $this : $other;
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    public function isNegative(): bool
    {
        return $this->cents < 0;
    }

    public function isPositive(): bool
    {
        return $this->cents > 0;
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }

    public function greaterThan(self $other): bool
    {
        return $this->cents > $other->cents;
    }

    public function greaterThanOrEqual(self $other): bool
    {
        return $this->cents >= $other->cents;
    }

    public function lessThan(self $other): bool
    {
        return $this->cents < $other->cents;
    }

    /** Plain decimal string, e.g. "1234.50" or "-30.00". */
    public function toDecimal(): string
    {
        $abs = abs($this->cents);

        return ($this->cents < 0 ? '-' : '').intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Display format, e.g. "$1,234.50" or "−$30.00". */
    public function format(): string
    {
        $abs = abs($this->cents);
        $formatted = '$'.number_format(intdiv($abs, 100)).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);

        return $this->cents < 0 ? '−'.$formatted : $formatted;
    }

    /** @return array{cents: int, formatted: string} */
    public function jsonSerialize(): array
    {
        return ['cents' => $this->cents, 'formatted' => $this->format()];
    }

    public function __toString(): string
    {
        return $this->toDecimal();
    }
}
