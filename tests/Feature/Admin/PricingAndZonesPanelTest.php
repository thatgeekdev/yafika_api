<?php

use App\Enums\PricingRuleStatus;
use App\Enums\RoleName;
use App\Filament\Pages\DeliveryCalculator;
use App\Filament\Resources\DeliveryPricingRules\Pages\CreateDeliveryPricingRule;
use App\Filament\Resources\DeliveryPricingRules\Pages\EditDeliveryPricingRule;
use App\Filament\Resources\DeliveryPricingRules\Pages\ListDeliveryPricingRules;
use App\Filament\Resources\ServiceZones\Pages\CreateServiceZone;
use App\Filament\Resources\ServiceZones\Pages\EditServiceZone;
use App\Filament\Resources\ServiceZones\Pages\ListServiceZones;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\DeliveryPricingRule;
use App\Models\ServiceZone;
use App\Models\Store;
use App\Models\User;
use App\Services\Delivery\PricingRuleService;
use App\Support\Geo\GeoJsonPolygon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel('admin');
    $this->admin = User::factory()->create()->assignRole(RoleName::Admin->value);
});

function pricingForm(array $override = []): array
{
    return array_merge([
        'base_fee' => '100',
        'per_km' => '20,50',
        'min_fee' => '150',
        'max_fee' => '500',
        'distance_factor' => '1,30',
        'courier_share' => '80',
        'notes' => null,
    ], $override);
}

describe('permissões', function () {
    it('o operador não vê tarifas, zonas nem o simulador', function () {
        $operator = User::factory()->create()->assignRole(RoleName::Operador->value);

        $this->actingAs($operator)->get('/admin/delivery-pricing-rules')->assertForbidden();
        $this->actingAs($operator)->get('/admin/service-zones')->assertForbidden();
        $this->actingAs($operator)->get('/admin/delivery-calculator')->assertForbidden();
    });

    it('o admin abre os três ecrãs', function () {
        $this->actingAs($this->admin)->get('/admin/delivery-pricing-rules')->assertOk();
        $this->actingAs($this->admin)->get('/admin/service-zones')->assertOk();
        $this->actingAs($this->admin)->get('/admin/delivery-calculator')->assertOk();
    });
});

describe('tarifas', function () {
    it('cria um rascunho em centavos e pontos-base, com auditoria', function () {
        Livewire::actingAs($this->admin)->test(CreateDeliveryPricingRule::class)
            ->fillForm(pricingForm())
            ->call('create')
            ->assertHasNoFormErrors();

        $rule = DeliveryPricingRule::query()->firstOrFail();

        expect($rule->status)->toBe(PricingRuleStatus::Draft)
            ->and($rule->base_fee_minor)->toBe(10000)
            ->and($rule->per_km_minor)->toBe(2050)
            ->and($rule->min_fee_minor)->toBe(15000)
            ->and($rule->max_fee_minor)->toBe(50000)
            ->and($rule->distance_factor_bps)->toBe(13000)
            ->and($rule->courier_share_bps)->toBe(8000)
            ->and($rule->version)->toBe(1)
            ->and(app(PricingRuleService::class)->activeAt())->toBeNull()
            ->and(AuditLog::query()->where('action', 'pricing_rule.draft_created')->exists())->toBeTrue();
    });

    it('recusa valores inválidos', function (array $override, string $field) {
        Livewire::actingAs($this->admin)->test(CreateDeliveryPricingRule::class)
            ->fillForm(pricingForm($override))
            ->call('create')
            ->assertHasFormErrors([$field]);

        expect(DeliveryPricingRule::query()->count())->toBe(0);
    })->with([
        'texto no preço' => [['base_fee' => 'abc'], 'base_fee'],
        'negativo' => [['per_km' => '-5'], 'per_km'],
        'três casas decimais' => [['min_fee' => '10,555'], 'min_fee'],
        'zeros a mais' => [['max_fee' => '99999999'], 'max_fee'],
        'máximo abaixo do mínimo' => [['min_fee' => '600', 'max_fee' => '500'], 'max_fee'],
        'factor abaixo de 1' => [['distance_factor' => '0,9'], 'distance_factor'],
        'factor acima de 5' => [['distance_factor' => '5,1'], 'distance_factor'],
        'parte acima de 100' => [['courier_share' => '101'], 'courier_share'],
    ]);

    it('edita um rascunho e mostra os valores como foram escritos', function () {
        $draft = app(PricingRuleService::class)->createDraft([
            'base_fee_minor' => 10000, 'per_km_minor' => 2050, 'distance_factor_bps' => 13000,
            'min_fee_minor' => 15000, 'max_fee_minor' => 50000, 'courier_share_bps' => 8000,
        ], $this->admin);

        Livewire::actingAs($this->admin)->test(EditDeliveryPricingRule::class, ['record' => $draft->getKey()])
            ->assertFormSet(['base_fee' => '100,00', 'per_km' => '20,50', 'distance_factor' => '1,3000', 'courier_share' => '80,00'])
            ->fillForm(['per_km' => '25'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($draft->fresh()->per_km_minor)->toBe(2500);
    });

    it('uma tarifa publicada não se edita', function () {
        $rule = DeliveryPricingRule::factory()->create();
        $service = app(PricingRuleService::class);
        $service->publish($rule, $this->admin);

        $this->actingAs($this->admin)->get("/admin/delivery-pricing-rules/{$rule->getKey()}/edit")->assertForbidden();
    });

    it('publica um rascunho e passa a ser a tarifa em vigor', function () {
        $draft = app(PricingRuleService::class)->createDraft([
            'base_fee_minor' => 10000, 'per_km_minor' => 2000, 'distance_factor_bps' => 13000,
            'min_fee_minor' => 15000, 'max_fee_minor' => 50000, 'courier_share_bps' => 8000,
        ], $this->admin);

        Livewire::actingAs($this->admin)->test(ListDeliveryPricingRules::class)
            ->callTableAction('publish', $draft)
            ->assertNotified('Tarifa publicada.');

        expect($draft->fresh()->status)->toBe(PricingRuleStatus::Published)
            ->and(app(PricingRuleService::class)->activeAt()?->id)->toBe($draft->id)
            ->and(AuditLog::query()->where('action', 'pricing_rule.published')->exists())->toBeTrue();
    });

    it('cria uma nova versão a partir de uma publicada sem a alterar', function () {
        $service = app(PricingRuleService::class);
        $published = $service->publish(DeliveryPricingRule::factory()->create(), $this->admin);

        Livewire::actingAs($this->admin)->test(ListDeliveryPricingRules::class)
            ->callTableAction('newVersion', $published)
            ->assertNotified();

        $draft = DeliveryPricingRule::query()->where('status', 'draft')->firstOrFail();

        expect($draft->version)->toBe($published->version + 1)
            ->and($draft->base_fee_minor)->toBe($published->base_fee_minor)
            ->and($service->activeAt()?->id)->toBe($published->id);
    });

    it('apaga um rascunho mas nunca uma tarifa publicada', function () {
        $service = app(PricingRuleService::class);
        $draft = DeliveryPricingRule::factory()->create();
        $published = $service->publish(DeliveryPricingRule::factory()->create(), $this->admin);

        Livewire::actingAs($this->admin)->test(ListDeliveryPricingRules::class)
            ->callTableAction('discard', $draft)
            ->assertNotified('Rascunho apagado.')
            ->assertTableActionHidden('discard', $published);

        expect(DeliveryPricingRule::query()->whereKey($draft->id)->exists())->toBeFalse()
            ->and(DeliveryPricingRule::query()->whereKey($published->id)->exists())->toBeTrue();
    });

    it('avisa quando não há tarifa publicada', function () {
        Livewire::actingAs($this->admin)->test(ListDeliveryPricingRules::class)
            ->assertSee('não há nenhuma tarifa publicada');
    });
});

describe('zonas', function () {
    it('cria uma zona a partir do GeoJSON colado, com auditoria', function () {
        $city = City::factory()->create();
        $geoJson = json_encode([
            'type' => 'FeatureCollection',
            'features' => [['type' => 'Feature', 'properties' => [], 'geometry' => [
                'type' => 'Polygon',
                'coordinates' => [[[34.76, -19.92], [34.94, -19.92], [34.94, -19.74], [34.76, -19.74], [34.76, -19.92]]],
            ]]],
        ]);

        Livewire::actingAs($this->admin)->test(CreateServiceZone::class)
            ->fillForm(['city_id' => $city->id, 'name' => 'Beira', 'is_active' => true, 'polygon' => $geoJson])
            ->call('create')
            ->assertHasNoFormErrors();

        $zone = ServiceZone::query()->firstOrFail();

        expect($zone->polygon['type'])->toBe('Polygon')
            ->and($zone->polygon['coordinates'][0])->toHaveCount(5)
            ->and($zone->contains(-19.84, 34.84))->toBeTrue()
            ->and(AuditLog::query()->where('action', 'service_zone.created')->exists())->toBeTrue();
    });

    it('recusa um contorno inválido com a razão', function (string $polygon) {
        $city = City::factory()->create();

        Livewire::actingAs($this->admin)->test(CreateServiceZone::class)
            ->fillForm(['city_id' => $city->id, 'name' => 'Beira', 'polygon' => $polygon])
            ->call('create')
            ->assertHasFormErrors(['polygon']);

        expect(ServiceZone::query()->count())->toBe(0);
    })->with([
        'não é JSON' => ['isto não é json'],
        'latitude e longitude trocadas' => ['{"type":"Polygon","coordinates":[[[-19.9,34.8],[-19.9,34.9],[-19.8,34.9],[-19.8,34.8]]]}'],
        'contorno que se cruza' => ['{"type":"Polygon","coordinates":[[[34.8,-19.9],[34.9,-19.8],[34.9,-19.9],[34.8,-19.8]]]}'],
    ]);

    it('edita e desactiva uma zona, com auditoria', function () {
        $zone = ServiceZone::factory()->create();

        Livewire::actingAs($this->admin)->test(EditServiceZone::class, ['record' => $zone->getKey()])
            ->fillForm(['is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($zone->fresh()->is_active)->toBeFalse()
            ->and(AuditLog::query()->where('action', 'service_zone.updated')->exists())->toBeTrue();
    });

    it('guarda o contorno inalterado ao editar só o nome', function () {
        $zone = ServiceZone::factory()->create();
        $before = $zone->polygon;

        Livewire::actingAs($this->admin)->test(EditServiceZone::class, ['record' => $zone->getKey()])
            ->fillForm(['name' => 'Beira centro 2'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($zone->fresh()->name)->toBe('Beira centro 2')
            ->and($zone->fresh()->polygon['coordinates'][0])->toEqual($before['coordinates'][0]);
    });

    it('avisa quando não há zona activa', function () {
        ServiceZone::factory()->create(['is_active' => false]);

        Livewire::actingAs($this->admin)->test(ListServiceZones::class)
            ->assertSee('não há nenhuma zona activa');
    });
});

describe('simulador de entrega', function () {
    beforeEach(function () {
        $this->city = City::factory()->create();
        ServiceZone::factory()->create(['city_id' => $this->city->id]);
        $this->store = Store::factory()->create([
            'city_id' => $this->city->id, 'latitude' => -19.84, 'longitude' => 34.84, 'max_delivery_radius_m' => null,
        ]);
        app(PricingRuleService::class)->publish(DeliveryPricingRule::factory()->create([
            'base_fee_minor' => 10000, 'per_km_minor' => 2000, 'distance_factor_bps' => 10000,
            'min_fee_minor' => 10000, 'max_fee_minor' => 100000, 'courier_share_bps' => 8000,
        ]), $this->admin);
    });

    function simulate($test, array $point): array
    {
        return $test
            ->set('data.store_id', $point['store'])
            ->set('data.latitude', $point['lat'])
            ->set('data.longitude', $point['lng'])
            ->call('calculate')
            ->get('result');
    }

    it('diz que entrega e quanto custa dentro da zona', function () {
        $result = simulate(
            Livewire::actingAs($this->admin)->test(DeliveryCalculator::class),
            ['store' => $this->store->id, 'lat' => '-19,85', 'lng' => '34,84'],
        );

        expect($result['ok'])->toBeTrue()
            ->and(implode(' ', $result['lines']))->toContain('Entregamos nesta morada')
            ->and(implode(' ', $result['lines']))->toContain('MT');
    });

    it('diz que não entrega fora da zona', function () {
        $result = simulate(
            Livewire::actingAs($this->admin)->test(DeliveryCalculator::class),
            ['store' => $this->store->id, 'lat' => '-19,61', 'lng' => '34,74'],
        );

        expect($result['ok'])->toBeFalse()
            ->and($result['lines'][0])->toContain('fora de todas as zonas');
    });

    it('recusa coordenadas trocadas', function () {
        $result = simulate(
            Livewire::actingAs($this->admin)->test(DeliveryCalculator::class),
            ['store' => $this->store->id, 'lat' => '34,84', 'lng' => '-19,85'],
        );

        expect($result['ok'])->toBeFalse()
            ->and($result['lines'][0])->toContain('Coordenadas inválidas');
    });

    it('lista todas as lojas e calcula para uma loja e uma morada em Maputo dentro de uma zona de Maputo', function () {
        $maputo = ServiceZone::factory()->create([
            'city_id' => $this->store->city_id,
            'name' => 'Maputo (teste)',
            'is_active' => true,
            'polygon' => GeoJsonPolygon::normalise(['type' => 'Polygon', 'coordinates' => [[[32.45, -26.05], [32.75, -26.05], [32.75, -25.80], [32.45, -25.80]]]]),
        ]);
        $store = Store::factory()->create(['city_id' => $maputo->city_id, 'latitude' => -25.9692, 'longitude' => 32.5732, 'max_delivery_radius_m' => 15000]);

        $component = Livewire::actingAs($this->admin)->test(DeliveryCalculator::class);
        $result = simulate($component, ['store' => $store->id, 'lat' => '-25,95', 'lng' => '32,58']);

        expect($result['ok'])->toBeTrue()
            ->and(implode(' ', $result['lines']))->toContain('Entregamos nesta morada');
    });
});
