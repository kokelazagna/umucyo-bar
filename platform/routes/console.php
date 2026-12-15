<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// D-115 step C: subscriptions with an overdue issued invoice become Past due (access is blocked only by Suspend).
Schedule::command('umucyo:billing:mark-overdue')->dailyAt('06:00');
