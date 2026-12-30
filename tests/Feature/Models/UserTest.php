<?php

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('creates valid users from the factory', function () {
    $user = User::factory()->create();

    expect($user->phone)->toMatch('/^\+258(82|83|84|85|86|87)\d{7}$/')
        ->and($user->status)->toBe(UserStatus::Active)
        ->and($user->isActive())->toBeTrue()
        ->and($user->email)->toBeNull();
});

it('defaults new accounts to active', function () {
    $user = User::query()->create([
        'name' => 'Ana',
        'phone' => '+258841111111',
        'password' => 'segredo123',
    ]);

    expect($user->fresh()?->status)->toBe(UserStatus::Active);
});

it('hashes the password', function () {
    $user = User::factory()->create(['password' => 'segredo123']);

    expect($user->password)->not->toBe('segredo123')
        ->and(password_verify('segredo123', $user->password))->toBeTrue();
});

it('never serialises the password', function () {
    expect(User::factory()->make()->toArray())->not->toHaveKey('password');
});

it('refuses two accounts with the same phone number', function () {
    User::factory()->create(['phone' => '+258841234567']);

    User::factory()->create(['phone' => '+258841234567']);
})->throws(QueryException::class);

it('refuses phone numbers that are not in E.164 format at database level', function () {
    DB::table('users')->insert([
        'name' => 'X', 'phone' => '841234567', 'password' => 'x', 'status' => 'active',
    ]);
})->throws(QueryException::class);

it('refuses unknown statuses at database level', function () {
    DB::table('users')->insert([
        'name' => 'X', 'phone' => '+258841234567', 'password' => 'x', 'status' => 'banned',
    ]);
})->throws(QueryException::class);

it('refuses accounts without phone and without email', function () {
    DB::table('users')->insert(['name' => 'X', 'password' => 'x', 'status' => 'active']);
})->throws(QueryException::class);

it('suspends an account and revokes all its tokens', function () {
    $user = User::factory()->create();
    $user->createToken('android');
    $user->createToken('tablet');

    $user->suspend();

    expect($user->fresh()?->isSuspended())->toBeTrue()
        ->and($user->tokens()->count())->toBe(0);
});

it('reactivates a suspended account', function () {
    $user = User::factory()->suspended()->create();

    $user->reactivate();

    expect($user->fresh()?->isActive())->toBeTrue();
});
