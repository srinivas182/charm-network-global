<?php

declare(strict_types=1);

namespace App\Domain\Settings;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;

/**
 * Sprint 25i · Company contact details members and customers see: the returns address (help
 * center, Books page, emails), and the support email, phone and card statement name used in
 * the auto-ship wording (25b). Edited on A23 by staff with an audited reason.
 */
final class CompanyDetails
{
    private const KEY = 'company';

    private const CACHE = 'settings.company';

    /** Returns address given by CNG in the change request of 21 Dec 2026. */
    public const DEFAULTS = [
        'returns_address' => "Charm Network Global / Billy Isaac\n305 Trilith Pkwy Ste 300 #1888\nFayetteville, GA 30214\nUnited States",
        'support_email' => null,   // TO BE CONFIRMED by CNG
        'support_phone' => null,   // TO BE CONFIRMED by CNG
        'billing_descriptor' => null, // TO BE CONFIRMED by CNG (the name on card statements, from NMI)
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{returns_address: string, support_email: string|null, support_phone: string|null, billing_descriptor: string|null} */
    public function get(): array
    {
        /** @var array<string, mixed> $v */
        $v = Cache::rememberForever(self::CACHE, fn (): array => PlatformSetting::query()->find(self::KEY)->value ?? []);

        return [
            'returns_address' => self::text($v['returns_address'] ?? null) ?? self::DEFAULTS['returns_address'],
            'support_email' => self::text($v['support_email'] ?? null),
            'support_phone' => self::text($v['support_phone'] ?? null),
            'billing_descriptor' => self::text($v['billing_descriptor'] ?? null),
        ];
    }

    /**
     * The returns address as separate lines, for emails and cards.
     *
     * @return list<string>
     */
    public function returnsLines(): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", $this->get()['returns_address'])), fn (string $l): bool => $l !== ''));
    }

    /** One line for emails: "Returns: send items to …". */
    public function returnsSentence(): string
    {
        $line = __('Returns: send items to :address, with your order number inside the parcel.', ['address' => implode(', ', $this->returnsLines())]);

        return is_string($line) ? $line : '';
    }

    /** @param array{returns_address: string, support_email: string|null, support_phone: string|null, billing_descriptor: string|null} $values */
    public function save(array $values, string $reason, User $actor): void
    {
        $before = $this->get();
        $after = [
            'returns_address' => self::text($values['returns_address']) ?? self::DEFAULTS['returns_address'],
            'support_email' => self::text($values['support_email']),
            'support_phone' => self::text($values['support_phone']),
            'billing_descriptor' => self::text($values['billing_descriptor']),
        ];
        PlatformSetting::query()->updateOrCreate(['key' => self::KEY], ['value' => $after]);
        Cache::forget(self::CACHE);
        $this->audit->record('company.details_changed', 'company', $reason, ['before' => $before, 'after' => $after], $actor);
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim(str_replace("\r\n", "\n", $value));

        return $value === '' ? null : $value;
    }
}
