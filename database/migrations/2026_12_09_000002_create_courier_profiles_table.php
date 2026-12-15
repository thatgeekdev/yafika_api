<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Candidatura de entregador: veículo e dois documentos (identificação e
 * rosto) guardados em disco privado. Os caminhos nunca saem pela API.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courier_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('vehicle_type', 16);
            $table->string('plate', 16)->nullable();
            $table->string('document_path');
            $table->string('face_path');
            $table->string('status', 16)->default('pending')->index();
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE courier_profiles ADD CONSTRAINT courier_profiles_status_check CHECK (status IN ('pending', 'approved', 'rejected'))");
            DB::statement("ALTER TABLE courier_profiles ADD CONSTRAINT courier_profiles_vehicle_check CHECK (vehicle_type IN ('mota', 'bicicleta', 'carro'))");
            // Mota e carro têm sempre matrícula; bicicleta nunca.
            DB::statement("ALTER TABLE courier_profiles ADD CONSTRAINT courier_profiles_plate_check CHECK ((vehicle_type = 'bicicleta' AND plate IS NULL) OR (vehicle_type <> 'bicicleta' AND plate IS NOT NULL))");
            // Uma rejeição tem sempre motivo.
            DB::statement("ALTER TABLE courier_profiles ADD CONSTRAINT courier_profiles_rejection_check CHECK (status <> 'rejected' OR rejection_reason IS NOT NULL)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_profiles');
    }
};
