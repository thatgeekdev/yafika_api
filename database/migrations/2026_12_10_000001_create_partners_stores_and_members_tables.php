<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Parceiros (empresas), as suas lojas e quem trabalha em cada loja.
 *
 * A comissão (pontos-base: 1000 = 10 %) fica vazia até a Yafika a definir
 * por parceiro: o valor é decisão comercial, nunca uma constante no código.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('nuit', 9)->nullable()->unique();
            $table->string('status', 16)->default('pending')->index();
            $table->unsignedSmallInteger('commission_bps')->nullable();
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->restrictOnDelete();
            $table->foreignId('city_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->string('slug', 160)->unique();
            $table->text('description')->nullable();
            $table->string('address_line', 255);
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->string('phone', 16)->nullable();
            $table->string('logo_path')->nullable();
            $table->boolean('is_published')->default(false);
            $table->boolean('is_paused')->default(false);
            $table->timestamps();

            $table->index(['city_id', 'is_published']);
            $table->index('partner_id');
        });

        Schema::create('store_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16);
            $table->timestamps();

            $table->unique(['store_id', 'user_id']);
            $table->index('user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE partners ADD CONSTRAINT partners_status_check CHECK (status IN ('pending', 'active', 'suspended'))");
            DB::statement('ALTER TABLE partners ADD CONSTRAINT partners_commission_check CHECK (commission_bps IS NULL OR commission_bps BETWEEN 0 AND 10000)');
            DB::statement("ALTER TABLE partners ADD CONSTRAINT partners_nuit_check CHECK (nuit IS NULL OR nuit ~ '^[0-9]{9}$')");
            DB::statement('ALTER TABLE stores ADD CONSTRAINT stores_latitude_check CHECK (latitude IS NULL OR latitude BETWEEN -90 AND 90)');
            DB::statement('ALTER TABLE stores ADD CONSTRAINT stores_longitude_check CHECK (longitude IS NULL OR longitude BETWEEN -180 AND 180)');
            // Ou tem as duas coordenadas ou nenhuma.
            DB::statement('ALTER TABLE stores ADD CONSTRAINT stores_coordinates_check CHECK ((latitude IS NULL) = (longitude IS NULL))');
            DB::statement("ALTER TABLE stores ADD CONSTRAINT stores_phone_check CHECK (phone IS NULL OR phone ~ '^\\+258[0-9]{9}$')");
            DB::statement("ALTER TABLE store_members ADD CONSTRAINT store_members_role_check CHECK (role IN ('owner', 'staff'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('store_members');
        Schema::dropIfExists('stores');
        Schema::dropIfExists('partners');
    }
};
