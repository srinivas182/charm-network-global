<?php

/*
|--------------------------------------------------------------------------
| Charm Network Global platform settings
|--------------------------------------------------------------------------
|
| Technical platform settings only. Compensation-plan values (rates, brackets,
| cycle lengths, hold days) live in versioned database settings
| (comp_plan_versions) so they can change without a deploy. See ADR-0003.
|
*/

return [

    // Single authoritative time zone for cycles, holds and reports (ADR-0005).
    // Timestamps are stored in UTC; business dates are calculated in this zone.
    'timezone' => env('CNG_TIMEZONE', 'America/New_York'),

    // All prices and payouts are in this currency, stored as integer cents (ADR-0002).
    'currency' => env('CNG_CURRENCY', 'USD'),

    // Root member: visitors without a sponsor link are placed under this ID.
    'root_member_id' => (int) env('CNG_ROOT_MEMBER_ID', 3333),

    // Temporary Super Admin access until roles arrive in Sprint 1:
    // comma-separated emails allowed into /admin and Horizon.
    'bootstrap_admins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CNG_BOOTSTRAP_ADMINS', '')),
    ))),

];
