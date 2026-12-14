<?php

use App\Models\Address;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;

/**
 * @return array<string, mixed>
 */
function addressPayload(array $overrides = []): array
{
    return array_merge([
        'label' => 'Casa',
        'neighborhood' => 'Macúti',
        'reference_point' => 'Ao lado da escola primária',
        'instructions' => 'Portão azul',
        'latitude' => -19.8330,
        'longitude' => 34.8500,
    ], $overrides);
}

beforeEach(function () {
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

it('creates an address and makes the first one the default', function () {
    $this->postJson('/api/v1/me/addresses', addressPayload())
        ->assertCreated()
        ->assertJsonPath('data.label', 'Casa')
        ->assertJsonPath('data.latitude', -19.833)
        ->assertJsonPath('data.is_default', true)
        ->assertJsonMissingPath('data.user_id');

    $this->postJson('/api/v1/me/addresses', addressPayload(['label' => 'Trabalho']))
        ->assertCreated()
        ->assertJsonPath('data.is_default', false);

    expect($this->user->addresses()->where('is_default', true)->count())->toBe(1);
});

it('moves the default when a new default address is created', function () {
    $first = Address::factory()->for($this->user)->default()->create();

    $second = $this->postJson('/api/v1/me/addresses', addressPayload(['label' => 'Trabalho', 'is_default' => true]))
        ->assertCreated()
        ->assertJsonPath('data.is_default', true)
        ->json('data.id');

    expect($first->fresh()->is_default)->toBeFalse()
        ->and(Address::query()->find($second)->is_default)->toBeTrue();
});

it('requires the reference point, the neighbourhood and a name', function (string $field) {
    $payload = addressPayload();
    unset($payload[$field]);

    $this->postJson('/api/v1/me/addresses', $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonValidationErrors($field, 'error.details.fields');
})->with(['reference_point', 'neighborhood', 'label', 'latitude', 'longitude']);

it('refuses points outside Mozambique and swapped coordinates', function (float $latitude, float $longitude) {
    $this->postJson('/api/v1/me/addresses', addressPayload(['latitude' => $latitude, 'longitude' => $longitude]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('longitude', 'error.details.fields');
})->with([
    'trocadas' => [34.8500, -19.8330],
    'zero' => [0.0, 0.0],
    'Lisboa' => [38.7223, -9.1393],
    'Joanesburgo' => [-26.2041, 28.0473],
]);

it('lists only my own addresses, default first', function () {
    $other = Address::factory()->create(['label' => 'Do outro']);
    Address::factory()->for($this->user)->create(['label' => 'Segunda']);
    Address::factory()->for($this->user)->default()->create(['label' => 'Predefinida']);

    $this->getJson('/api/v1/me/addresses')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.label', 'Predefinida')
        ->assertJsonPath('data.1.label', 'Segunda');

    expect($other->fresh())->not->toBeNull();
});

it('answers 404 for another customer\'s address on every action', function () {
    $foreign = Address::factory()->create();

    $this->getJson("/api/v1/me/addresses/{$foreign->id}")->assertNotFound()->assertJsonPath('error.code', 'not_found');
    $this->patchJson("/api/v1/me/addresses/{$foreign->id}", ['label' => 'Roubada'])->assertNotFound();
    $this->deleteJson("/api/v1/me/addresses/{$foreign->id}")->assertNotFound();

    expect($foreign->fresh()->label)->not->toBe('Roubada');
});

it('does not let a client move an address to someone else by sending user_id', function () {
    $mine = Address::factory()->for($this->user)->create();
    $stranger = User::factory()->create();

    $this->patchJson("/api/v1/me/addresses/{$mine->id}", ['user_id' => $stranger->id, 'label' => 'Nova'])->assertOk();

    expect($mine->fresh()->user_id)->toBe($this->user->id)
        ->and($mine->fresh()->label)->toBe('Nova');
});

it('updates part of an address', function () {
    $address = Address::factory()->for($this->user)->create(['reference_point' => 'Antiga referência']);

    $this->patchJson("/api/v1/me/addresses/{$address->id}", ['reference_point' => 'Junto ao mercado do Estoril'])
        ->assertOk()
        ->assertJsonPath('data.reference_point', 'Junto ao mercado do Estoril')
        ->assertJsonPath('data.label', 'Casa');
});

it('makes another address the default on request', function () {
    $first = Address::factory()->for($this->user)->default()->create();
    $second = Address::factory()->for($this->user)->create();

    $this->patchJson("/api/v1/me/addresses/{$second->id}", ['is_default' => true])->assertOk();

    expect($first->fresh()->is_default)->toBeFalse()
        ->and($second->fresh()->is_default)->toBeTrue();
});

it('hands the default to another address when the default one is unset, and keeps a single address as default', function () {
    $only = Address::factory()->for($this->user)->default()->create();

    $this->patchJson("/api/v1/me/addresses/{$only->id}", ['is_default' => false])->assertOk();
    expect($only->fresh()->is_default)->toBeTrue();

    $other = Address::factory()->for($this->user)->create();

    $this->patchJson("/api/v1/me/addresses/{$only->id}", ['is_default' => false])->assertOk();

    expect($only->fresh()->is_default)->toBeFalse()
        ->and($other->fresh()->is_default)->toBeTrue();
});

it('deletes an address and promotes another when the default is deleted', function () {
    $default = Address::factory()->for($this->user)->default()->create();
    $older = Address::factory()->for($this->user)->create();
    $newer = Address::factory()->for($this->user)->create();

    $this->deleteJson("/api/v1/me/addresses/{$default->id}")->assertNoContent();

    expect(Address::query()->find($default->id))->toBeNull()
        ->and($newer->fresh()->is_default)->toBeTrue()
        ->and($older->fresh()->is_default)->toBeFalse();
});

it('allows at most 10 addresses per customer', function () {
    Address::factory()->count(10)->for($this->user)->create();

    $this->postJson('/api/v1/me/addresses', addressPayload())
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'address_limit_reached');

    expect($this->user->addresses()->count())->toBe(10);

    // O limite é por cliente: outro cliente não é afectado.
    Sanctum::actingAs(User::factory()->create());
    $this->postJson('/api/v1/me/addresses', addressPayload())->assertCreated();
});

it('applies the address policy: only the owner', function () {
    $address = Address::factory()->for($this->user)->create();
    $stranger = User::factory()->create();

    foreach (['view', 'update', 'delete'] as $ability) {
        expect(Gate::forUser($this->user)->allows($ability, $address))->toBeTrue()
            ->and(Gate::forUser($stranger)->allows($ability, $address))->toBeFalse();
    }
});
