<?php

use App\Domain\Operations\QueueHeartbeat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Nightly business run (cycles, forfeits, auto-ship, instalments, reminders, Shopify, payout draft).
// Runs hourly but does the work once per business day in the platform time zone.
Schedule::command('cng:daily')->hourly()->withoutOverlapping()->onOneServer();

// Support ticket statuses from Zendesk.
Schedule::command('cng:support-sync')->hourly()->withoutOverlapping()->onOneServer();

// Heartbeats for the go-live check and monitoring: the scheduler ran, and a queue worker answered.
Schedule::call(fn () => Cache::put('heartbeat.scheduler', now()->toIso8601String(), now()->addDay()))->everyMinute()->name('heartbeat')->onOneServer();
Schedule::job(new QueueHeartbeat)->everyMinute()->onOneServer();
