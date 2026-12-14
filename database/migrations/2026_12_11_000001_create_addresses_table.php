<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moradas de entrega do cliente. Na Beira muitas ruas não têm nome nem número,
 * por isso o ponto no mapa e a referência ("ao lado da escola…") são
 * obrigatórios.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 50);
            $table->string('neighborhood', 100);
            $table->string('reference_point', 255);
            $table->string('instructions', 300)->nullable();
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index('user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE addresses ADD CONSTRAINT addresses_latitude_check CHECK (latitude BETWEEN -90 AND 90)');
            DB::statement('ALTER TABLE addresses ADD CONSTRAINT addresses_longitude_check CHECK (longitude BETWEEN -180 AND 180)');
            // No máximo uma morada predefinida por cliente.
            DB::statement('CREATE UNIQUE INDEX addresses_one_default_per_user ON addresses (user_id) WHERE is_default');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('addresses');
    }
};
