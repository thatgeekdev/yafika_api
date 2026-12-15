<?php

use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('returns the signed-in account', function () {
    $user = User::factory()->create(['name' => 'Ana', 'phone' => '+258841234567']);
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.name', 'Ana')
        ->assertJsonPath('data.phone', '+258841234567')
        ->assertJsonMissingPath('data.password');
});

it('requires authentication', function () {
    $this->getJson('/api/v1/me')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
});

it('updates the name and the email', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/me', ['name' => 'Ana Sitoe', 'email' => ' Ana@Exemplo.co.mz '])
        ->assertOk()
        ->assertJsonPath('data.name', 'Ana Sitoe')
        ->assertJsonPath('data.email', 'ana@exemplo.co.mz');
});

it('lets the user remove the email', function () {
    $user = User::factory()->withEmail()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/me', ['email' => ''])->assertOk()->assertJsonPath('data.email', null);
});

it('refuses an email used by another account', function () {
    User::factory()->create(['email' => 'ocupado@exemplo.co.mz']);
    Sanctum::actingAs(User::factory()->create());

    $this->patchJson('/api/v1/me', ['email' => 'ocupado@exemplo.co.mz'])
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['email']]]]);
});

it('ignores fields the user may not change', function () {
    $user = User::factory()->create(['phone' => '+258841234567']);
    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/me', ['phone' => '+258851111111', 'status' => 'active', 'name' => 'Novo'])
        ->assertOk();

    expect($user->fresh()?->phone)->toBe('+258841234567');
});
