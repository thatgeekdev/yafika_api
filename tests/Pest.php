<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests boot the Laravel application and run inside a database
| transaction (RefreshDatabase) against the PostgreSQL test database
| (yafika_test), so constraints behave exactly as in production.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * The in-memory SMS driver used by the test suite (SMS_DRIVER=array).
 */
function sms(): App\Services\Sms\ArraySmsSender
{
    $sender = app(App\Contracts\SmsSender::class);

    assert($sender instanceof App\Services\Sms\ArraySmsSender);

    return $sender;
}
