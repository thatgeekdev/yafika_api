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
| Concurrency tests run real parallel processes against the database, so they
| cannot live inside a rolled-back transaction: they commit and clean up after
| themselves (see tests/Concurrency/Parallel.php).
*/
pest()->extend(TestCase::class)
    ->in('Concurrency');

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

/**
 * A courier the dispatch may use: role, approved application and active account.
 */
function approvedCourier(array $attributes = []): App\Models\User
{
    $user = App\Models\User::factory()->create($attributes);
    $user->assignRole(App\Enums\RoleName::Entregador->value);
    App\Models\CourierProfile::factory()->for($user)->approved()->create();

    return $user->fresh();
}

/** Uma imagem PNG sólida, para testes de fotos. */
function imagePngBytes(int $w, int $h): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, (int) imagecolorallocate($img, 120, 14, 34));
    ob_start();
    imagepng($img);

    return (string) ob_get_clean();
}
