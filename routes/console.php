<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('jays:calendar-reminders')->dailyAt('08:00')->timezone('Africa/Nairobi');
Schedule::command('jays:document-expiry')->dailyAt('08:15')->timezone('Africa/Nairobi');
Schedule::command('jays:retention-report')->weekly()->timezone('Africa/Nairobi');
