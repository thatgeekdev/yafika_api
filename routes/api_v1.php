<?php

use App\Http\Controllers\Api\V1\Auth\OtpController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 routes — prefix /api/v1, names api.v1.*
|--------------------------------------------------------------------------
*/

Route::get('health', HealthController::class)->name('health');

Route::prefix('auth')->name('auth.')->group(function () {
    Route::post('otp', OtpController::class)->middleware('throttle:otp')->name('otp');

    Route::middleware('throttle:auth')->group(function () {
        Route::post('register', RegisterController::class)->name('register');
    });
});
