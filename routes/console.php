<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled tasks (run with `php artisan schedule:work` locally)
|--------------------------------------------------------------------------
*/

// Expired API tokens are useless; keep the table small.
Schedule::command('sanctum:prune-expired --hours=24')->daily();
