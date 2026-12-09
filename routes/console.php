<?php

use Illuminate\Support\Facades\Schedule;

// Nightly business run (cycles, forfeits, auto-ship, instalments, reminders, Shopify).
// Runs hourly but does the work once per business day in the platform time zone.
Schedule::command('cng:daily')->hourly()->withoutOverlapping()->onOneServer();
