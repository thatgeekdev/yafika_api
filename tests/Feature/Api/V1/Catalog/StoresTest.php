<?php

use App\Models\Category;
use App\Models\City;
use App\Models\Partner;
use App\Models\Store;
use App\Models\StoreHour;
use Illuminate\Support\Carbon;

function openEveryDay(Store $store, string $opens = '00:00:00', string $closes = '23:59:00'): Store
{
    foreach (range(1, 7) as $day) {
        StoreHour::factory()->create([
            'store_id' => $store->id,
            'day_of_week' => $day,
            'opens_at' => $opens,
            'closes_at' => $closes,
        ]);
    }

    return $store;
}

it('lists only published stores of active partners in active cities', function () {
    $visible = Store::factory()->create(['name' => 'Cantinho da Beira']);
    Store::factory()->unpublished()->create(['name' => 'Rascunho']);
    Store::factory()->for(Partner::factory()->suspended())->create(['name' => 'Parceiro suspenso']);
    Store::factory()->for(Partner::factory()->pending())->create(['name' => 'Parceiro pendente']);
    Store::factory()->for(City::factory()->state(['is_active' => false]))->create(['name' => 'Outra cidade']);

    $this->getJson('/api/v1/stores')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $visible->id)
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('meta.page', 1)
        ->assertJsonPath('meta.per_page', 20);
});

it('needs no sign-in but never exposes partner or member data', function () {
    $store = Store::factory()->for(Partner::factory()->state(['commission_bps' => 1500, 'nuit' => '400123456']))->create();

    $response = $this->getJson('/api/v1/stores')->assertOk();
    $body = $response->getContent();

    expect($body)->not->toContain('commission')
        ->and($body)->not->toContain('400123456')
        ->and($body)->not->toContain('partner_id')
        ->and($body)->not->toContain('logo_path');

    $this->getJson("/api/v1/stores/{$store->id}")->assertOk();
});

it('shows the store fields the app needs', function () {
    $store = Store::factory()->create([
        'name' => 'Padaria Macúti',
        'logo_path' => 'stores/logo.png',
        'latitude' => -19.8321,
        'longitude' => 34.8456,
    ]);
    $store->categories()->attach(Category::factory()->create(['slug' => 'padaria', 'name' => 'Padaria']));
    StoreHour::factory()->create(['store_id' => $store->id, 'day_of_week' => 1, 'opens_at' => '07:00:00', 'closes_at' => '19:00:00']);

    $this->getJson("/api/v1/stores/{$store->id}")
        ->assertOk()
        ->assertJsonPath('data.name', 'Padaria Macúti')
        ->assertJsonPath('data.latitude', -19.8321)
        ->assertJsonPath('data.categories.0.slug', 'padaria')
        ->assertJsonPath('data.hours.0', ['day_of_week' => 1, 'opens_at' => '07:00', 'closes_at' => '19:00'])
        ->assertJsonPath('data.logo_url', fn ($url) => is_string($url) && str_ends_with($url, 'stores/logo.png'))
        ->assertJsonStructure(['data' => ['id', 'slug', 'address_line', 'phone', 'is_open', 'is_paused', 'accepting_orders']]);
});

it('answers 404 for a store that is not published, suspended or unknown, without saying which', function () {
    $draft = Store::factory()->unpublished()->create();
    $suspended = Store::factory()->for(Partner::factory()->suspended())->create();

    foreach ([$draft->id, $suspended->id, 999999] as $id) {
        $this->getJson("/api/v1/stores/{$id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');
        $this->getJson("/api/v1/stores/{$id}/menu")->assertNotFound();
    }
});

it('filters by category slug and ignores inactive categories', function () {
    $restaurants = Category::factory()->create(['slug' => 'restaurantes']);
    $pharmacy = Category::factory()->create(['slug' => 'farmacia']);
    $hidden = Category::factory()->create(['slug' => 'oculta', 'is_active' => false]);

    $a = Store::factory()->create(['name' => 'A']);
    $a->categories()->attach($restaurants);
    $b = Store::factory()->create(['name' => 'B']);
    $b->categories()->attach($pharmacy);
    $c = Store::factory()->create(['name' => 'C']);
    $c->categories()->attach($hidden);

    $this->getJson('/api/v1/stores?category=restaurantes')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $a->id);

    $this->getJson('/api/v1/stores?category=oculta')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/stores?category=nao-existe')->assertOk()->assertJsonCount(0, 'data');
});

it('searches by name without treating wildcards as patterns', function () {
    Store::factory()->create(['name' => 'Sabores do Chaimite']);
    Store::factory()->create(['name' => 'Padaria Macúti']);
    Store::factory()->create(['name' => 'Desconto 50% Mercado']);

    $this->getJson('/api/v1/stores?q=chaimite')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Sabores do Chaimite');

    $this->getJson('/api/v1/stores?q=MACÚTI')->assertOk()->assertJsonCount(1, 'data');

    // "%" e "_" são caracteres normais, não "qualquer coisa".
    $this->getJson('/api/v1/stores?q='.urlencode('%'))->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Desconto 50% Mercado');
    $this->getJson('/api/v1/stores?q='.urlencode('_'))->assertOk()->assertJsonCount(0, 'data');
});

it('filters the stores that are open now, in the Maputo time zone', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 12:00', 'Africa/Maputo')); // segunda

    $open = openEveryDay(Store::factory()->create(['name' => 'Aberta']));
    $closed = Store::factory()->create(['name' => 'Fechada']);
    StoreHour::factory()->create(['store_id' => $closed->id, 'day_of_week' => 1, 'opens_at' => '18:00:00', 'closes_at' => '22:00:00']);
    Store::factory()->create(['name' => 'Sem horário']);

    $this->getJson('/api/v1/stores?open_now=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $open->id)
        ->assertJsonPath('data.0.is_open', true)
        ->assertJsonPath('meta.total', 1);

    $all = $this->getJson('/api/v1/stores')->assertOk()->json('data');
    expect(collect($all)->pluck('is_open', 'name')->all())
        ->toBe(['Aberta' => true, 'Fechada' => false, 'Sem horário' => false]);

    Carbon::setTestNow();
});

it('marks a paused store as open but not accepting orders', function () {
    $store = openEveryDay(Store::factory()->paused()->create());

    $this->getJson("/api/v1/stores/{$store->id}")
        ->assertOk()
        ->assertJsonPath('data.is_open', true)
        ->assertJsonPath('data.is_paused', true)
        ->assertJsonPath('data.accepting_orders', false);
});

it('paginates with page and per_page and caps per_page at 50', function () {
    Store::factory()->count(5)->sequence(
        ['name' => 'Loja 1'], ['name' => 'Loja 2'], ['name' => 'Loja 3'], ['name' => 'Loja 4'], ['name' => 'Loja 5'],
    )->create();

    $this->getJson('/api/v1/stores?per_page=2&page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'Loja 3')
        ->assertJsonPath('meta', ['page' => 2, 'per_page' => 2, 'total' => 5]);

    $this->getJson('/api/v1/stores?per_page=51')->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
    $this->getJson('/api/v1/stores?page=0')->assertUnprocessable();
});

it('paginates the open-now list too', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-14 12:00', 'Africa/Maputo'));
    foreach (['A', 'B', 'C'] as $name) {
        openEveryDay(Store::factory()->create(['name' => $name]));
    }

    $this->getJson('/api/v1/stores?open_now=1&per_page=2&page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'C')
        ->assertJsonPath('meta.total', 3);

    Carbon::setTestNow();
});

it('does not run a query per store when listing', function () {
    Store::factory()->count(12)->create();

    $count = 0;
    DB::listen(function () use (&$count) {
        $count++;
    });

    $this->getJson('/api/v1/stores')->assertOk()->assertJsonCount(12, 'data');

    expect($count)->toBeLessThan(12);
});

it('limits the public catalog per IP address', function () {
    foreach (range(1, 120) as $ignored) {
        $this->getJson('/api/v1/stores?per_page=1')->assertOk();
    }

    $this->getJson('/api/v1/stores')->assertStatus(429);
});
