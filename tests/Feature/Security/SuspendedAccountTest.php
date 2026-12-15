<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

it('refuses every request from an account suspended outside the app', function () {
    $user = User::factory()->create();
    $token = $user->createToken('Telemóvel')->plainTextToken;

    // A status changed directly, without User::suspend(): tokens still exist.
    DB::table('users')->where('id', $user->id)->update(['status' => 'suspended']);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/me')
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'account_suspended');
});

it('lets a pending account use its token', function () {
    $user = User::factory()->pending()->create();
    $token = $user->createToken('Telemóvel')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/me')->assertOk();
});

it('signs a user out at once when the account is suspended', function () {
    $user = User::factory()->create();
    $token = $user->createToken('Telemóvel')->plainTextToken;

    $user->suspend();

    $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/me')->assertStatus(401);
});
