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

    // Test mode before launch: every SMS code (sign-in, joining, confirmations) is 123456 and the code
    // screens say so. On while the Twilio secrets are missing; the go-live check fails while it is on.
    'test_sign_in' => (bool) env('CNG_TEST_SIGN_IN', false),

    /*
     * Pre-launch test mode (CNG tests on the live site before go-live). While it is on, a service
     * whose keys are not saved yet on A15 (Avalara, Lulu, card payments, payouts) uses its built-in
     * test stand-in instead of refusing, so testing is never blocked: $0 tax, nothing printed, test
     * cards only, test payouts. Saved keys always win. Defaults to the sign-in test mode; the
     * Go-live check fails while it is on, and the database is reset before go-live.
     */
    'test_mode' => (bool) env('CNG_TEST_MODE', env('CNG_TEST_SIGN_IN', false)),

    // Root member: visitors without a sponsor link are placed under this ID.
    'root_member_id' => (int) env('CNG_ROOT_MEMBER_ID', 3333),

    // Owner account created by `php artisan cng:install` (William Isaac Mills, root member).
    'owner' => [
        'name' => env('CNG_OWNER_NAME', 'William Isaac Mills'),
        'email' => env('CNG_OWNER_EMAIL', 'owner@cng.test'),
        'phone' => env('CNG_OWNER_PHONE'),
    ],

    // Versions of the documents a member accepts when joining (D1). Bump when the text changes.
    'agreements' => [
        'distributor_agreement' => env('CNG_AGREEMENT_VERSION', '2026-12'),
        'cancellation_right' => '2026-12',
        'income_disclosure' => env('CNG_IDS_VERSION', '2026-12'),
        'age_18' => '2026-12', // Minimum age 18 — TO BE CONFIRMED by CNG
        'sms_consent' => '2026-12',
    ],

    // The client's Shopify store (clothing). Member links append ?ref=<id or name>.
    'shop_url' => env('CNG_SHOP_URL', 'https://billyisaac.shop'),

    // Sprint 29g · Order lines that are not clothing and never count as clothing volume or commission:
    // shipping protection added at checkout (Seel Worry-Free Purchase, Route). Matched by vendor, or by
    // a word in the line's title, ignoring case.
    'shopify_not_clothing' => [
        'vendors' => ['Seel', 'Route'],
        'titles' => ['Worry-Free Purchase', 'Shipping Protection', 'Package Protection'],
    ],

    // Sprint 29g · A paid clothing order with no package shipped after this many days is listed as late on A5.
    'shopify_late_after_days' => (int) env('CNG_SHOPIFY_LATE_AFTER_DAYS', 5),

    // How long a sponsor link is remembered for a visitor (days).
    'sponsor_cookie_days' => 30,

    // Staff are signed out after this many minutes without activity in the Super Admin.
    'admin_idle_minutes' => (int) env('CNG_ADMIN_IDLE_MINUTES', 30),

];
