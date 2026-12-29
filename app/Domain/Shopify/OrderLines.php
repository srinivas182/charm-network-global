<?php

declare(strict_types=1);

namespace App\Domain\Shopify;

use App\Support\Money\Money;
use Throwable;

/**
 * Sprint 29g · Reads the line items of a Shopify order: which lines are not clothing (shipping
 * protection such as Seel Worry-Free Purchase, configured in cng.shopify_not_clothing) and which
 * vendors the clothing comes from (to group late shipments by supplier).
 */
final class OrderLines
{
    /**
     * @param  array<string, mixed>  $payload  order payload (webhook shape)
     * @return array{excludedCents: int, vendors: list<string>}
     */
    public static function read(array $payload): array
    {
        $excluded = Money::zero();
        $vendors = [];

        foreach ((array) ($payload['line_items'] ?? []) as $line) {
            if (! is_array($line)) {
                continue;
            }

            $vendor = trim((string) ($line['vendor'] ?? ''));

            if (self::isNotClothing($vendor, (string) ($line['title'] ?? ''))) {
                $quantity = (int) ($line['current_quantity'] ?? $line['quantity'] ?? 0);
                $amount = self::money($line['price'] ?? '0')->times(max(0, $quantity))->minus(self::money($line['total_discount'] ?? '0'));
                $excluded = $amount->isPositive() ? $excluded->plus($amount) : $excluded;

                continue;
            }

            if ($vendor !== '' && ! in_array($vendor, $vendors, true)) {
                $vendors[] = mb_substr($vendor, 0, 120);
            }
        }

        return ['excludedCents' => $excluded->cents, 'vendors' => $vendors];
    }

    public static function isNotClothing(string $vendor, string $title): bool
    {
        /** @var array{vendors?: list<string>, titles?: list<string>} $rules */
        $rules = (array) config('cng.shopify_not_clothing', []);

        foreach ($rules['vendors'] ?? [] as $name) {
            if ($vendor !== '' && strcasecmp($vendor, $name) === 0) {
                return true;
            }
        }

        foreach ($rules['titles'] ?? [] as $word) {
            if ($word !== '' && stripos($title, $word) !== false) {
                return true;
            }
        }

        return false;
    }

    private static function money(mixed $value): Money
    {
        try {
            return Money::of(is_numeric($value) ? (string) $value : '0');
        } catch (Throwable) {
            return Money::zero();
        }
    }
}
