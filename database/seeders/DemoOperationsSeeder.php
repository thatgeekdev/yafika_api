<?php

namespace Database\Seeders;

use App\Enums\CourierStatus;
use App\Enums\PricingRuleStatus;
use App\Enums\RoleName;
use App\Models\City;
use App\Models\CourierProfile;
use App\Models\DeliveryPricingRule;
use App\Models\Partner;
use App\Models\ServiceZone;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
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

        $this->user('+258840000001', 'Cliente de Teste', $password, RoleName::Cliente);
        $operator = $this->user('+258840000002', 'Operador de Teste', $password, RoleName::Operador, 'operador@yafika.test');
        $this->user('+258840000003', 'Admin de Teste', $password, RoleName::Admin, 'admin@yafika.test');
        $partner = $this->user('+258840000004', 'Parceiro de Teste', $password, null, 'parceiro@yafika.test');
        $courier = $this->user('+258840000005', 'Entregador de Teste', $password, RoleName::Entregador);

        $store = Store::query()->orderBy('id')->firstOrFail();
        if (StoreMember::query()->where('store_id', $store->id)->where('user_id', $partner->id)->doesntExist()) {
            (new StoreMember)->forceFill(['store_id' => $store->id, 'user_id' => $partner->id, 'role' => 'owner'])->save();
        }

        if (CourierProfile::query()->where('user_id', $courier->id)->doesntExist()) {
            (new CourierProfile)->forceFill([
                'user_id' => $courier->id,
                'vehicle_type' => 'mota',
                'plate' => 'ABC 123 MC',
                'document_path' => 'demo/documento.jpg',
                'face_path' => 'demo/rosto.jpg',
                'status' => CourierStatus::Approved,
                'reviewed_by_id' => $operator->id,
                'reviewed_at' => now(),
            ])->save();
        }
    }

    private function user(string $phone, string $name, string $password, ?RoleName $role, ?string $email = null): User
    {
        $user = User::query()->where('phone', $phone)->first();

        if ($user === null) {
            $user = new User(['name' => $name, 'phone' => $phone, 'email' => $email, 'password' => $password]);
            $user->forceFill(['phone_verified_at' => now()])->save();
        }

        if ($email !== null && $user->email === null) {
            $user->forceFill(['email' => $email])->save();
        }

        if ($role !== null && ! $user->hasRole($role->value)) {
            $user->assignRole($role->value);
        }

        return $user;
    }
}
