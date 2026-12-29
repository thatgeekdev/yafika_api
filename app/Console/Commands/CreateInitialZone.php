<?php

namespace App\Console\Commands;

use App\Models\City;
use App\Models\ServiceZone;
use App\Services\Admin\AuditLogger;
use App\Support\Geo\GeoJsonPolygon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CreateInitialZone extends Command
{
    /**
     * Rectângulo que cobre a cidade da Beira (Manga, Macuti, Munhava, Ponta Gêa,
     * Matacuane, o aeroporto…): longitude 34,76 a 34,94 e latitude -19,92 a -19,74.
     * É um ponto de partida; a equipa afina o contorno em /admin → Zonas de entrega.
     */
    private const BEIRA = [[34.76, -19.92], [34.94, -19.92], [34.94, -19.74], [34.76, -19.74]];

    protected $signature = 'zone:create-beira';

    protected $description = 'Cria a zona de entrega inicial da Beira, se a cidade ainda não tiver nenhuma. Pode correr-se mais de uma vez sem duplicar.';

    public function handle(AuditLogger $audit): int
    {
        $city = City::query()->where('slug', 'beira')->first();

        if ($city === null) {
            $this->error('A cidade da Beira não existe. Corra primeiro: php artisan db:seed --class=CitySeeder');

            return self::FAILURE;
        }

        if (ServiceZone::query()->where('city_id', $city->id)->exists()) {
            $this->info('A Beira já tem zonas de entrega. Não foi alterado nada (edite-as em /admin → Zonas de entrega).');

            return self::SUCCESS;
        }

        $polygon = GeoJsonPolygon::normalise(['type' => 'Polygon', 'coordinates' => [self::BEIRA]]);

        DB::transaction(function () use ($city, $polygon, $audit): void {
            $zone = ServiceZone::query()->create([
                'city_id' => $city->id,
                'name' => 'Beira (zona inicial)',
                'polygon' => $polygon,
                'is_active' => true,
            ]);

            $audit->record('service_zone.created', $zone, [], $zone->only(['city_id', 'name', 'is_active', 'polygon']));
        });

        $this->info('Zona "Beira (zona inicial)" criada e activa.');

        return self::SUCCESS;
    }
}
