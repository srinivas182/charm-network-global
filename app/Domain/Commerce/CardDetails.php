<?php

declare(strict_types=1);

namespace App\Domain\Commerce;

/**
 * Display details of a new card, as reported by the secure card fields (never the number).
 */
final readonly class CardDetails
{
    public function __construct(public string $token, public ?string $brand, public ?string $last4, public ?string $expiry) {}

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'card.token' => ['required', 'string', 'max:200'],
            'card.brand' => ['nullable', 'string', 'max:20'],
            'card.last4' => ['nullable', 'string', 'regex:/^\d{4}$/'],
            'card.expiry' => ['nullable', 'string', 'max:7'],
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $s = static fn (string $k): ?string => isset($data[$k]) && $data[$k] !== '' ? (string) $data[$k] : null;

        return new self((string) $data['token'], $s('brand'), $s('last4'), $s('expiry'));
    }

    public function saveFor(int $memberId, string $vaultId, string $gateway): PaymentMethod
    {
        PaymentMethod::query()->where('member_id', $memberId)->update(['is_default' => false]);

        return PaymentMethod::create([
            'member_id' => $memberId,
            'gateway' => $gateway,
            'vault_id' => $vaultId,
            'brand' => $this->brand,
            'last4' => $this->last4,
            'expiry' => $this->expiry,
            'is_default' => true,
        ]);
    }
}
