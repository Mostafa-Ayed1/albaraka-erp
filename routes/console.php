<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('appointments:expire-pending')->everyFiveMinutes();
Schedule::command('appointments:send-reminders')->dailyAt('18:00')->timezone('Africa/Cairo');
