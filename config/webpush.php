<?php

use NotificationChannels\WebPush\PushSubscription;

/*
| Phone notifications (Web Push). The VAPID keys identify CNG to the browsers' push services.
| Generate them once per environment with `php artisan webpush:vapid` (writes .env), keep them
| secret and never change them, or every member must turn notifications on again.
*/

return [
    'vapid' => [
        'subject' => env('VAPID_SUBJECT', 'mailto:support@charmnetworkglobal.com'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'pem_file' => env('VAPID_PEM_FILE'),
    ],
    'model' => PushSubscription::class,
    'table_name' => 'push_subscriptions',
    'database_connection' => env('WEBPUSH_DB_CONNECTION'),
    'client_options' => ['timeout' => 15],
    'automatic_padding' => env('WEBPUSH_AUTOMATIC_PADDING', true),
];
