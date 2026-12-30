<?php

namespace Database\Seeders;

use App\Enums\PricingRuleStatus;
use App\Models\City;
use App\Models\DeliveryPricingRule;
use App\Models\Partner;
use App\Models\ServiceZone;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Contas e dados mínimos para testar a API de ponta a ponta (Postman). Só em desenvolvimento
 * e staging: recusa correr em produção. A palavra-passe é de teste e vem de DEMO_PASSWORD.
 *
 *   php artisan db:seed --class=DemoOperationsSeeder
 */
class DemoOperationsSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Dados de demonstração nunca correm em produção.');
        }

        $this->call([RolesAndPermissionsSeeder::class, DemoCatalogSeeder::class]);

        $password = (string) config('app.demo_password');
        $city = City::query()->where('slug', 'beira')->firstOrFail();

        // Zona de entrega e tarifa publicada, sem as quais não há cotação.
        if (ServiceZone::query()->where('city_id', $city->id)->doesntExist()) {
            (new ServiceZone)->forceFill([
                'city_id' => $city->id,
                'name' => 'Beira centro',
                'polygon' => ['type' => 'Polygon', 'coordinates' => [[[34.80, -19.88], [34.90, -19.88], [34.90, -19.78], [34.80, -19.78], [34.80, -19.88]]]],
                'is_active' => true,
            ])->save();
        }

        if (DeliveryPricingRule::query()->where('status', PricingRuleStatus::Published->value)->doesntExist()) {
            (new DeliveryPricingRule)->forceFill([
                'version' => 1,
                'status' => PricingRuleStatus::Published,
                'currency' => 'MZN',
                'base_fee_minor' => 10000,
                'per_km_minor' => 2000,
                'distance_factor_bps' => 13000,
                'min_fee_minor' => 15000,
                'max_fee_minor' => 50000,
                'courier_share_bps' => 8000,
                'valid_from' => now()->subDay(),
                'published_at' => now()->subDay(),
            ])->save();
        }

        // Comissão de teste (10 %) nos parceiros de demonstração.
        Partner::query()->whereNull('commission_bps')->update(['commission_bps' => 1000]);

        // Todas as contas de teste (clientes, equipa, parceiros, entregadores).
        $this->call(DemoUsersSeeder::class);
    }
}
