<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('pins:import-sporten')
    ->dailyAt('04:30')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(180)
    ->appendOutputTo(storage_path('logs/sporten-import.log'));

Schedule::command('pins:import-eventibg')
    ->dailyAt('05:10')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(180)
    ->appendOutputTo(storage_path('logs/eventibg-import.log'));

Schedule::command('pins:import-aktualnitenovini')
    ->dailyAt('05:40')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(180)
    ->appendOutputTo(storage_path('logs/aktualnitenovini-import.log'));

Schedule::command('pins:import-kupibileti')
    ->weeklyOn(1, '06:00')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(180)
    ->appendOutputTo(storage_path('logs/kupibileti-import.log'));

Schedule::command('pins:import-bilet')
    ->weeklyOn(2, '06:30')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(240)
    ->appendOutputTo(storage_path('logs/bilet-import.log'));

Schedule::command('pins:collapse-duplicate-events')
    ->dailyAt('11:00')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(30)
    ->appendOutputTo(storage_path('logs/duplicate-events.log'));

Schedule::command('pins:promote-started')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('pins:prune-photos')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

Schedule::command('pins:make-thumbs')
    ->everyFiveMinutes()
    ->withoutOverlapping(30);

Schedule::command('pins:discord-today')
    ->dailyAt('08:00')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(30)
    ->appendOutputTo(storage_path('logs/discord-today.log'));

Schedule::command('pins:discord-live')
    ->hourly()
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(50)
    ->appendOutputTo(storage_path('logs/discord-live.log'));

Schedule::command('bugs:trello')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/trello-bugs.log'));

Schedule::command('trello:watch')
    ->dailyAt('03:20')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/trello-watch.log'));
