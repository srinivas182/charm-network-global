<?php

use App\Domain\Operations\QueueHeartbeat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Nightly business run (cycles, forfeits, auto-ship, instalments, reminders, Shopify, payout draft).
// Runs hourly but does the work once per business day in the platform time zone.
Schedule::command('cng:daily')->hourly()->withoutOverlapping()->onOneServer();

// Payout statuses from PayQuicker (paid, or failed and returned to the wallet).
Schedule::command('cng:payouts-sync')->hourly()->withoutOverlapping()->onOneServer();

// Sprint 29c · Paymenture identity checks have no webhook: read pending ones back hourly.
Schedule::command('cng:paymenture-kyc-sync')->hourly()->withoutOverlapping()->onOneServer();

// Sprint 29i · Members' store accounts and 20% codes: missing or out of date ones, every hour.
Schedule::command('cng:shopify-members-sync')->hourly()->withoutOverlapping()->onOneServer();

// Scheduled announcements and event reminders (a day and an hour before).
Schedule::command('cng:comms-tick')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('cng:api-tick')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('cng:fx-refresh')->dailyAt('05:10')->onOneServer();

// Support ticket statuses from Zendesk.
Schedule::command('cng:support-sync')->hourly()->withoutOverlapping()->onOneServer();

// Sprint 29f · New and changed Zendesk Help Center articles for the help assistant.
Schedule::command('cng:zendesk-help-import')->dailyAt('04:20')->timezone('America/New_York')->withoutOverlapping()->onOneServer();

// Personal data past its keeping period (config/cng-retention.php), at 03:15 New York time.
Schedule::command('cng:retention')->dailyAt('03:15')->timezone('America/New_York')->withoutOverlapping()->onOneServer();

// Heartbeats for the go-live check and monitoring: the scheduler ran, and a queue worker answered.
Schedule::call(fn () => Cache::put('heartbeat.scheduler', now()->toIso8601String(), now()->addDay()))->everyMinute()->name('heartbeat')->onOneServer();
Schedule::job(new QueueHeartbeat)->everyMinute()->onOneServer();
