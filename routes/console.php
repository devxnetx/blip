<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Imports take from one minute to hours. In the background they do not hold up what is due in the same minute.
// The new Facebook events of every city, once a day.
Schedule::command('pins:import-facebook --lanes=3')
    ->dailyAt('02:10')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(720)
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/facebook-import.log'));

Schedule::command('pins:import-sporten')
    ->dailyAt('04:30')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(180)
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/sporten-import.log'));

Schedule::command('pins:import-eventibg')
    ->dailyAt('05:10')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(180)
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/eventibg-import.log'));

Schedule::command('pins:import-aktualnitenovini')
    ->dailyAt('05:40')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(180)
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/aktualnitenovini-import.log'));

Schedule::command('pins:import-kupibileti')
    ->days([1, 4])
    ->at('06:00')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(180)
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/kupibileti-import.log'));

Schedule::command('pins:import-bilet')
    ->days([2, 5])
    ->at('06:30')
    ->timezone('Europe/Sofia')
    ->withoutOverlapping(240)
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/bilet-import.log'));

// Before the hourly and the morning posts, so Discord never names an event twice.
Schedule::command('pins:collapse-duplicate-events')
    ->hourlyAt(50)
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

Schedule::command('embeds:make-thumbs')
    ->everyTenMinutes()
    ->withoutOverlapping(30)
    ->runInBackground();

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
