<?php

use App\Models\Address;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function addressViolates(Closure $callback): void
{
    expect(fn () => DB::transaction($callback))->toThrow(QueryException::class);
}

it('belongs to one customer, who can have several', function () {
    $user = User::factory()->create();
    Address::factory()->count(3)->for($user)->create();

    expect($user->addresses)->toHaveCount(3);
});

it('keeps the reference point, which is mandatory', function () {
    $address = Address::factory()->create(['reference_point' => 'Em frente à paragem da Munhava']);

    expect($address->fresh()->reference_point)->toBe('Em frente à paragem da Munhava');

    addressViolates(fn () => DB::table('addresses')->insert([
        'user_id' => User::factory()->create()->id, 'label' => 'Casa', 'neighborhood' => 'Macúti',
        'latitude' => -19.8, 'longitude' => 34.8, 'created_at' => now(), 'updated_at' => now(),
    ]));
});

it('refuses impossible coordinates', function () {
    addressViolates(fn () => Address::factory()->create(['latitude' => 95]));
    addressViolates(fn () => Address::factory()->create(['longitude' => -181]));
});

it('allows only one default address per customer', function () {
    $user = User::factory()->create();
    Address::factory()->for($user)->default()->create();

    addressViolates(fn () => Address::factory()->for($user)->default()->create());

    // Outro cliente pode ter a sua; o mesmo cliente pode ter várias não predefinidas.
    Address::factory()->default()->create();
    Address::factory()->for($user)->count(2)->create();

    expect($user->addresses()->where('is_default', true)->count())->toBe(1);
});

it('is removed together with its customer', function () {
    $address = Address::factory()->create();

    $address->user->delete();

    expect(Address::query()->count())->toBe(0);
});
