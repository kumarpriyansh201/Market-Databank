<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('markets:sync')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->onFailure(fn () => Log::error('Scheduled market quote synchronization command failed.'));

Schedule::command('markets:sync-news')
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->onFailure(fn () => Log::error('Scheduled market news synchronization command failed.'));
