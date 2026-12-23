<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('subscriptions:generate-notifications')
    ->dailyAt('09:00')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(30);

Schedule::command('subscriptions:send-notifications')
    ->everyMinute()
    ->withoutOverlapping(30);

Schedule::command('media:cleanup-temporary-uploads')
    ->hourly()
    ->withoutOverlapping();

Schedule::command('orders:recover-confirmation-emails')
    ->everyFiveMinutes()
    ->withoutOverlapping(30);
