<?php

use App\Enums\StoreMemberRole;
use App\Exceptions\ApiException;
use App\Filament\Parceiro\Pages\EditStoreProfile;
use App\Models\MediaFile;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use App\Services\Media\ImageStore;
use App\Support\MediaUrl;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

function pngBytes(int $w, int $h): string
{
    return imagePngBytes($w, $h);
}

it('reduz a foto, tira os metadados e guarda na base de dados', function () {
    $media = app(ImageStore::class)->store(pngBytes(3000, 2000), null, 1024);

    expect($media->width)->toBe(1024)
        ->and($media->height)->toBe(683)
        ->and($media->size_bytes)->toBeLessThan(200_000)
        ->and($media->reference())->toStartWith('media:'.$media->id.'.')
        ->and(MediaFile::bytes($media->id))->toStartWith('RIFF');
});

it('nunca aumenta uma foto pequena e corta em quadrado quando pedido', function () {
    $small = app(ImageStore::class)->store(pngBytes(200, 100), null, 1024);
    expect([$small->width, $small->height])->toBe([200, 100]);

    $square = app(ImageStore::class)->store(pngBytes(800, 400), null, 512, square: true);
    expect([$square->width, $square->height])->toBe([400, 400]);
});

it('recusa o que não é imagem, mesmo com extensão de imagem', function () {
    expect(fn () => app(ImageStore::class)->store('<?php echo 1;', null))->toThrow(ApiException::class);
    expect(fn () => app(ImageStore::class)->store('<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>', null))->toThrow(ApiException::class);
    expect(fn () => app(ImageStore::class)->store(str_repeat('a', ImageStore::MAX_INPUT_BYTES + 1), null))->toThrow(ApiException::class);
});

it('serve a foto com cache longo, sem cookies, e responde 304', function () {
    $media = app(ImageStore::class)->store(pngBytes(300, 300), null);
    $url = MediaUrl::public($media->reference());

    $response = $this->get($url)->assertOk()
        ->assertHeader('Content-Type', $media->mime)
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Cache-Control'))->toContain('immutable')->toContain('max-age=31536000')
        ->and($response->headers->getCookies())->toBeEmpty();

    $this->get($url, ['If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);
});

it('só serve com o id e o hash certos', function () {
    $media = app(ImageStore::class)->store(pngBytes(100, 100), null);

    $this->get('/media/'.$media->id.'/'.str_repeat('0', 12))->assertNotFound();
    $this->get('/media/999999/'.substr($media->hash, 0, 12))->assertNotFound();
    $this->get('/media/'.$media->id.'/curto')->assertNotFound();
});

it('MediaUrl entende referências da base de dados e caminhos antigos', function () {
    expect(MediaUrl::public(null))->toBeNull()
        ->and(MediaUrl::public('media:lixo'))->toBeNull()
        ->and(MediaUrl::public('products/a.jpg'))->toContain('products/a.jpg');
});

describe('foto de perfil', function () {
    it('envia, mostra no /me e troca apagando a anterior', function () {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $first = $this->post('/api/v1/me/avatar', ['photo' => UploadedFile::fake()->image('a.jpg', 1200, 800)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.id', $user->id);
        $url = $first->json('data.avatar_url');
        expect($url)->toContain('/media/')->and(DB::table('media_files')->count())->toBe(1);

        $this->get($url)->assertOk();

        $second = $this->post('/api/v1/me/avatar', ['photo' => UploadedFile::fake()->image('b.png', 900, 900)], ['Accept' => 'application/json'])->assertOk();
        expect($second->json('data.avatar_url'))->not->toBe($url)
            ->and(DB::table('media_files')->count())->toBe(1);
        $this->get($url)->assertNotFound();

        $this->getJson('/api/v1/me')->assertJsonPath('data.avatar_url', $second->json('data.avatar_url'));
    });

    it('a foto de perfil sai em quadrado de até 512 px', function () {
        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/v1/me/avatar', ['photo' => UploadedFile::fake()->image('a.jpg', 2000, 1000)], ['Accept' => 'application/json'])->assertOk();

        $media = MediaFile::query()->sole();
        expect([$media->width, $media->height])->toBe([512, 512]);
    });

    it('remove a foto', function () {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $this->post('/api/v1/me/avatar', ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertOk();

        $this->deleteJson('/api/v1/me/avatar')->assertOk()->assertJsonPath('data.avatar_url', null);

        expect(DB::table('media_files')->count())->toBe(0)->and($user->fresh()->avatar_path)->toBeNull();
    });

    it('recusa ficheiros que não são fotos e pede login', function () {
        Sanctum::actingAs(User::factory()->create());

        $this->post('/api/v1/me/avatar', ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->post('/api/v1/me/avatar', ['photo' => UploadedFile::fake()->create('x.svg', 10, 'image/svg+xml')], ['Accept' => 'application/json'])->assertStatus(422);
        $this->postJson('/api/v1/me/avatar', [])->assertStatus(422);

        expect(DB::table('media_files')->count())->toBe(0);
    });

    it('sem login não envia', function () {
        $this->postJson('/api/v1/me/avatar', [])->assertStatus(401);
    });
});

describe('painel do parceiro', function () {
    it('o dono muda o logótipo e o antigo é apagado', function () {
        $this->seed(RolesAndPermissionsSeeder::class);
        $store = Store::factory()->create();
        $owner = User::factory()->create();
        StoreMember::query()->create(['store_id' => $store->id, 'user_id' => $owner->id, 'role' => StoreMemberRole::Owner->value]);
        Filament::setCurrentPanel('parceiro');
        $this->actingAs($owner);
        Filament::setTenant($store);

        $old = app(ImageStore::class)->store(pngBytes(300, 300), $owner, 512);
        $store->update(['logo_path' => $old->reference()]);

        Livewire::test(EditStoreProfile::class)
            ->fillForm(['logo_path' => null, 'address_line' => 'Av. 25 de Setembro'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($store->fresh()->logo_path)->toBeNull()
            ->and(DB::table('media_files')->where('id', $old->id)->exists())->toBeFalse();
    });
});
