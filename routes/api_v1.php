<?php

use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 — /api/v1
|--------------------------------------------------------------------------
*/

Route::get('health', HealthController::class)->name('health');
