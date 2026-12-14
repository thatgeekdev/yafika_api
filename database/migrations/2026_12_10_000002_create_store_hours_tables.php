<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Horário semanal das lojas e dias excepcionais (feriados, folgas, horário
 * especial). As horas são locais da loja (Africa/Maputo); quem pergunta se a
 * loja está aberta converte o instante UTC para esse fuso.
 *
 * Fechar depois da meia-noite: closes_at menor ou igual a opens_at significa
 * "fecha no dia seguinte" (ex.: 18:00 → 02:00).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('day_of_week'); // 1 = segunda … 7 = domingo (ISO)
            $table->time('opens_at');
            $table->time('closes_at');
            $table->timestamps();

            $table->unique(['store_id', 'day_of_week', 'opens_at']);
        });

        Schema::create('store_hour_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->boolean('is_closed')->default(true);
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->string('reason', 150)->nullable();
            $table->timestamps();

            $table->unique(['store_id', 'date']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE store_hours ADD CONSTRAINT store_hours_day_check CHECK (day_of_week BETWEEN 1 AND 7)');
            DB::statement('ALTER TABLE store_hours ADD CONSTRAINT store_hours_span_check CHECK (opens_at <> closes_at)');
            // Fechado: sem horas. Horário especial: com as duas horas.
            DB::statement('ALTER TABLE store_hour_exceptions ADD CONSTRAINT store_hour_exceptions_shape_check CHECK ((is_closed AND opens_at IS NULL AND closes_at IS NULL) OR (NOT is_closed AND opens_at IS NOT NULL AND closes_at IS NOT NULL AND opens_at <> closes_at))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('store_hour_exceptions');
        Schema::dropIfExists('store_hours');
    }
};
