<?php

/*
|--------------------------------------------------------------------------
| Compensation plan v30 (CNG Software Functional Verification Checklist v30)
|--------------------------------------------------------------------------
|
| Source of truth for the seeded live plan. All money values are integer cents.
| Changing the live plan later happens through a new comp_plan_versions row
| (Super Admin → Comp plan settings), never by editing this file in production.
|
*/

$cp = static fn (int $rank, int $min, ?int $max, array $levels): array => [
    'rank' => $rank, 'min_cents' => $min, 'max_cents' => $max, 'level_cents' => $levels,
];

return [
    'payable_levels' => 5,
    'root_member_id' => 3333,

    'books' => [
        'price_cents' => 19999,
        'shipping_us_cents' => 2000,
        'shipping_international_cents' => 2500,
        // Level 1..5
        'level_cents' => [13333, 1333, 333, 133, 133],
    ],

    'clothing' => [
        // Own clothing purchase must exceed $99.99 in the cycle (i.e. at least $100.00).
        'qualifying_min_cents' => 10000,
        'requires_books_autoship' => true,
        'matching' => 'lesser_of_two',
        'brackets' => [
            $cp(1, 10000, 19999, [1000, 700, 500, 300, 100]),
            $cp(2, 20000, 29999, [2000, 800, 600, 400, 200]),
            $cp(3, 30000, 39999, [3000, 900, 700, 500, 300]),
            $cp(4, 40000, 49999, [4000, 1000, 800, 600, 400]),
            $cp(5, 50000, 59999, [5000, 1100, 900, 700, 500]),
            $cp(6, 60000, 69999, [6000, 1200, 1000, 800, 600]),
            $cp(7, 70000, 79999, [7000, 1300, 1100, 900, 700]),
            $cp(8, 80000, 89999, [8000, 1400, 1200, 1000, 800]),
            $cp(9, 90000, 99999, [10000, 1900, 1600, 1400, 1200]),
            $cp(10, 100000, 109999, [11000, 2000, 1700, 1500, 1300]),
            $cp(11, 110000, 119999, [12000, 2100, 1800, 1600, 1400]),
            $cp(12, 120000, 133332, [15000, 2200, 1900, 1700, 1500]),
            $cp(13, 133333, null, [33333, 5555, 4444, 3333, 2222]),
        ],
    ],

    'deflation' => [
        // Levels 2-5 only; Level 1 is never deflated and is kept in its own ledger bucket.
        'levels' => [2, 3, 4, 5],
        'bracket_cents' => 833333,
        // Bracket 1 pays 100%, each further bracket half the previous, indefinitely.
        'rate' => 'halving',
        'rounding' => 'down',
    ],

    'cycle' => [
        'days' => 30,
        'restart_window_days' => 30,
    ],

    'payouts' => [
        'hold_days' => 13,
    ],

    // Business rules CNG can change from A10 (each change is a new plan version with a start date).
    'rules' => [
        // Who receives the share of a forfeited position: the next active upline ('roll_up'),
        // CNG ('company'), or the downline is treated as sitting under root 3333 ('root').
        'forfeited_downline' => 'roll_up',
        // Books commissions for an upline who is dormant at the time of the sale.
        'books_unqualified_upline' => 'roll_up',
        // Clothing commissions for an upline without auto-ship + own clothing over $99.99.
        // Checklist Scenario D suggests 'company'; TO BE CONFIRMED by William.
        'clothing_unqualified_upline' => 'roll_up',
        // Clothing mid-cycle upgrades (spec 3.5.1): 'difference' (A, pay up to the new bracket),
        // 'full' (B, full new-bracket rate again) or 'standalone' (C, price the purchase on its own).
        // MCS recommendation A; TO BE CONFIRMED by William.
        'clothing_mid_cycle_method' => 'difference',
        // Whether a dormant member's restart Books purchase pays their uplines. QA-23 says "$0.00 to
        // and from a dormant member", so the default is no; TO BE CONFIRMED by William.
        'restart_purchase_pays' => false,
        // Smallest released balance sent in a payout batch, in cents.
        'payout_minimum_cents' => 100,
        // Whether an approved KYC check is needed before payouts ("KYC verified where required").
        'kyc_required_for_payout' => true,
        // Auto-ship: days after the first declined charge on which it is retried (3 attempts over 5 days).
        'autoship_retry_days' => [2, 5],
        // Auto-ship: days before the charge date that the member is reminded.
        'autoship_reminder_days' => 3,
        // Days before the restart deadline that dormant members are reminded.
        'restart_reminder_days' => [14, 7, 3, 1],
        // Days after a Shopify order during which staff may assign it to a member.
        'shopify_manual_assign_days' => 14,
    ],

    'fees' => [
        'join_fee_cents' => 3333,
        'instalment_cents' => 5555,
        'instalments' => 3,
        'lump_sum_cents' => 17998,
        'chargeback_fee_cents' => 5000,
    ],
];
