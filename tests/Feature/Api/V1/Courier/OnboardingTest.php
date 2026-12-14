<?php

use App\Enums\CourierStatus;
use App\Models\CourierProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake(config('filesystems.documents_disk'));
});

/**
 * @return array<string, mixed>
 */
function onboardingPayload(array $overrides = []): array
{
    return array_merge([
        'vehicle_type' => 'mota',
        'plate' => 'abc 123 mc',
        'document_photo' => UploadedFile::fake()->image('bi.jpg', 800, 600),
        'face_photo' => UploadedFile::fake()->image('rosto.png', 600, 600),
    ], $overrides);
}

it('requires a signed-in account', function () {
    $this->postJson('/api/v1/courier/onboarding', onboardingPayload())->assertUnauthorized();
    $this->getJson('/api/v1/courier/onboarding')->assertUnauthorized();
});

it('stores the application as pending and keeps the documents on the private disk', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->post('/api/v1/courier/onboarding', onboardingPayload(), ['Accept' => 'application/json']);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.vehicle_type', 'mota')
        ->assertJsonPath('data.plate', 'ABC 123 MC')
        ->assertJsonPath('data.documents_sent', true)
        ->assertJsonMissingPath('data.document_path')
        ->assertJsonMissingPath('data.face_path');

    $profile = CourierProfile::query()->where('user_id', $user->id)->sole();
    $disk = Storage::disk(config('filesystems.documents_disk'));

    expect($profile->status)->toBe(CourierStatus::Pending)
        ->and($profile->document_path)->toStartWith("courier-documents/{$user->id}/")
        ->and($profile->face_path)->toStartWith("courier-documents/{$user->id}/")
        ->and($profile->document_path)->not->toBe($profile->face_path)
        ->and($disk->exists($profile->document_path))->toBeTrue()
        ->and($disk->exists($profile->face_path))->toBeTrue();
});

it('does not give the courier role before approval', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->post('/api/v1/courier/onboarding', onboardingPayload(), ['Accept' => 'application/json'])->assertCreated();

    expect($user->fresh()->hasRole('entregador'))->toBeFalse()
        ->and($user->fresh()->canReceiveDeliveries())->toBeFalse();
});

it('accepts a bicycle without plate and refuses a plate for it', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->post('/api/v1/courier/onboarding', onboardingPayload(['vehicle_type' => 'bicicleta', 'plate' => 'ABC 123 MC']), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed');

    $this->post('/api/v1/courier/onboarding', onboardingPayload(['vehicle_type' => 'bicicleta', 'plate' => null]), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.plate', null);
});

it('requires a plate for motorcycles and cars', function (string $vehicle) {
    Sanctum::actingAs(User::factory()->create());

    $this->post('/api/v1/courier/onboarding', onboardingPayload(['vehicle_type' => $vehicle, 'plate' => null]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('plate', 'error.details.fields');
})->with(['mota', 'carro']);

it('rejects documents that are not photos or are too big', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->post('/api/v1/courier/onboarding', onboardingPayload([
        'document_photo' => UploadedFile::fake()->create('bi.pdf', 100, 'application/pdf'),
        'face_photo' => UploadedFile::fake()->image('rosto.jpg')->size(6000),
    ]), ['Accept' => 'application/json'])
        ->assertUnprocessable();

    expect(CourierProfile::query()->count())->toBe(0);
});

it('requires both photos', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->post('/api/v1/courier/onboarding', ['vehicle_type' => 'mota', 'plate' => 'ABC 123 MC'], ['Accept' => 'application/json'])
        ->assertUnprocessable();
});

it('refuses a second application while the first is pending or approved', function (CourierStatus $status) {
    $user = User::factory()->create();
    CourierProfile::factory()->for($user)->state(['status' => $status->value])->create();
    Sanctum::actingAs($user);

    $this->post('/api/v1/courier/onboarding', onboardingPayload(), ['Accept' => 'application/json'])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'onboarding_already_submitted');
})->with([CourierStatus::Pending, CourierStatus::Approved]);

it('lets a rejected courier send a new application and removes the old files', function () {
    $user = User::factory()->create();
    $disk = Storage::disk(config('filesystems.documents_disk'));
    $disk->put('courier-documents/old/document.jpg', 'x');
    $disk->put('courier-documents/old/face.jpg', 'x');
    $profile = CourierProfile::factory()->for($user)->rejected('Documento ilegível.')->create([
        'document_path' => 'courier-documents/old/document.jpg',
        'face_path' => 'courier-documents/old/face.jpg',
    ]);
    Sanctum::actingAs($user);

    $this->post('/api/v1/courier/onboarding', onboardingPayload(), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.rejection_reason', null);

    $profile->refresh();
    expect(CourierProfile::query()->count())->toBe(1)
        ->and($profile->status)->toBe(CourierStatus::Pending)
        ->and($profile->reviewed_at)->toBeNull()
        ->and($disk->exists('courier-documents/old/document.jpg'))->toBeFalse()
        ->and($disk->exists($profile->document_path))->toBeTrue();
});

it('shows the application to its owner only', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    CourierProfile::factory()->for($owner)->rejected('Documento ilegível.')->create();

    Sanctum::actingAs($owner);
    $this->getJson('/api/v1/courier/onboarding')
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.rejection_reason', 'Documento ilegível.');

    Sanctum::actingAs($other);
    $this->getJson('/api/v1/courier/onboarding')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
});

it('refuses a suspended account', function () {
    $user = User::factory()->suspended()->create();
    Sanctum::actingAs($user);

    $this->post('/api/v1/courier/onboarding', onboardingPayload(), ['Accept' => 'application/json'])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'account_suspended');
});

it('limits the number of uploads per account', function () {
    $user = User::factory()->create();
    CourierProfile::factory()->for($user)->create();
    Sanctum::actingAs($user);

    foreach (range(1, 10) as $ignored) {
        $this->post('/api/v1/courier/onboarding', onboardingPayload(), ['Accept' => 'application/json'])->assertStatus(409);
    }

    $this->post('/api/v1/courier/onboarding', onboardingPayload(), ['Accept' => 'application/json'])->assertStatus(429);
});
