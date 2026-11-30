<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ─── SmartCharge Tanzania Scheduled Tasks ────────────────────────────────────

// Mark Agent Boxes offline when heartbeat timeout is exceeded (every 5 min)
Schedule::command('devices:detect-offline')->everyFiveMinutes();

// Automatically timeout stale dispatched/acknowledged device commands (every minute)
Schedule::command('iot:timeout-commands')->everyMinute();

// Expire pending payments that have passed their expires_at timestamp (every 5 min)
Schedule::command('payments:expire-stale')->everyFiveMinutes();

// Send pending notifications (every minute)
Schedule::command('notifications:dispatch-pending')->everyMinute();
