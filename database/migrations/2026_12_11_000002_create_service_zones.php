<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Zonas de cobertura (polígono GeoJSON) e raio máximo de entrega por loja.
 * A verificação "ponto dentro do polígono" faz-se em PHP, sem PostGIS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            // GeoJSON Polygon: {"type":"Polygon","coordinates":[[[lng,lat],...]]}
            $table->json('polygon');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['city_id', 'is_active']);
        });

        Schema::table('stores', function (Blueprint $table) {
            // Valor comercial, configurável: nulo = a loja só está limitada pela zona.
            $table->unsignedInteger('max_delivery_radius_m')->nullable()->after('longitude');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE stores ADD CONSTRAINT stores_radius_check CHECK (max_delivery_radius_m IS NULL OR max_delivery_radius_m BETWEEN 1 AND 100000)');
        }
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn('max_delivery_radius_m');
        });
        Schema::dropIfExists('service_zones');
    }
};
