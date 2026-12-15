<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API
|--------------------------------------------------------------------------
|
| Every public API route is versioned. Version 1 lives in routes/api_v1.php
| and is served under /api/v1. A future breaking change gets its own file
| and prefix (v2) while v1 keeps working for older app versions.
|
*/

Route::prefix('v1')
    ->name('api.v1.')
    ->group(base_path('routes/api_v1.php'));
