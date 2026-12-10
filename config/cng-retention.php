<?php

/*
| How long personal data is kept (days), applied every night by `php artisan cng:retention`.
| null = keep (no automatic deletion). The legal record periods below are TO BE CONFIRMED by
| CNG's counsel and stay switched off until then; the housekeeping periods are on.
*/
return [
    // Housekeeping: on by default.
    'sessions' => env('CNG_KEEP_SESSIONS_DAYS', 90),            // signed-in session records, from last activity
    'devices' => env('CNG_KEEP_DEVICES_DAYS', 400),             // remembered devices, from last sign-in
    'abandoned_joins' => env('CNG_KEEP_ABANDONED_JOINS_DAYS', 30), // unfinished sign-ups, from expiry
    'failed_jobs' => env('CNG_KEEP_FAILED_JOBS_DAYS', 30),      // failed background jobs (their data can hold personal details)

    // Legal records: TO BE CONFIRMED. null = keep.
    'kyc_images' => env('CNG_KEEP_KYC_IMAGES_DAYS'),            // ID images, from review (the review result is always kept)
    'replaced_tax_numbers' => env('CNG_KEEP_REPLACED_TINS_DAYS'), // full tax numbers on replaced W-9/W-8BEN forms
    'closed_ticket_text' => env('CNG_KEEP_CLOSED_TICKETS_DAYS'), // support ticket wording, from last update once solved or closed
    'retail_customer_names' => env('CNG_KEEP_RETAIL_NAMES_DAYS'), // customer names in retail sales logs, from the sale date
];
