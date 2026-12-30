<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cities where Yafika may operate. Only Beira is active in the MVP; the table
 * exists so that zones, stores and prices can later be configured per city.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->char('country_code', 2)->default('MZ');
            $table->string('timezone', 64)->default('Africa/Maputo');
            $table->char('currency', 3)->default('MZN');
            $table->boolean('is_active')->default(false)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cities');
    }
};
