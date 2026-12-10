<?php

declare(strict_types=1);

namespace App\Domain\Recognition;

/**
 * The badges members can earn. Every badge rewards healthy activity: buying and keeping the
 * product, learning, serving customers, helping new people. None is about income, rank or how
 * many people someone recruited (FTC guidance on earnings representations).
 */
final class Badges
{
    /** key => [label, icon, description] */
    public const CATALOG = [
        'first_books' => ['First Books Package', 'book', 'Bought their first Books Package.'],
        'autoship_3' => ['3 cycles in a row', 'repeat', 'Kept the Books Package going for 3 cycles in a row.'],
        'autoship_6' => ['6 cycles in a row', 'repeat', 'Kept the Books Package going for 6 cycles in a row.'],
        'autoship_12' => ['12 cycles in a row', 'trophy', 'Kept the Books Package going for 12 cycles in a row.'],
        'first_retail' => ['First retail customer', 'heart', 'Logged their first sale to a retail customer.'],
        'website_live' => ['Website published', 'globe', 'Published their own website.'],
        'mentor_3' => ['Helping hand', 'hands', 'Helped 3 people they enrolled finish “First 7 days”.'],
        'academy' => ['Course complete', 'award', 'Finished an Academy course.'],
    ];

    public const STREAKS = [3, 6, 12];

    /** Filters for the celebrations feed. A key ending in ":" matches every badge that starts with it. */
    public const GROUPS = [
        'new' => ['first_books'],
        'loyal' => ['autoship_3', 'autoship_6', 'autoship_12'],
        'learning' => ['academy:', 'mentor_3'],
        'customers' => ['first_retail', 'website_live'],
    ];

    /** @return array{label: string, icon: string, description: string, course: string|null} */
    public static function describe(string $badge, ?string $course = null): array
    {
        $key = str_starts_with($badge, 'academy:') ? 'academy' : $badge;
        [$label, $icon, $description] = self::CATALOG[$key] ?? [$badge, 'award', ''];

        return ['label' => $label, 'icon' => $icon, 'description' => $description, 'course' => $course];
    }
}
