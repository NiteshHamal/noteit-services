<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled jobs (run by `php artisan schedule:work`)
|--------------------------------------------------------------------------
*/

// Remove expired API tokens (Postman / external clients) once a day.
Schedule::command('sanctum:prune-expired', ['--hours' => config('noteit.token_retention_hours')])
    ->dailyAt('03:15')
    ->onOneServer()
    ->withoutOverlapping();

// Clear expired password-reset tokens.
Schedule::command('auth:clear-resets')->dailyAt('03:30')->onOneServer();
