<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// P5 - proposal schedule (waktu final Pending keputusan Owner). Idempotent commands.
Schedule::command('finance:evaluate-alerts')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('finance:generate-summaries --type=daily')->dailyAt('01:15')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('finance:generate-summaries --type=weekly')->weeklyOn(1, '01:30')->timezone('Asia/Jakarta')->withoutOverlapping();
Schedule::command('finance:generate-summaries --type=monthly')->monthlyOn(1, '02:00')->timezone('Asia/Jakarta')->withoutOverlapping();
