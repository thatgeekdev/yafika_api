<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Entregas, ofertas ao entregador e presença/posição dos entregadores.
 *
 * O estado da entrega é separado do estado do pedido: o pedido diz o que a loja
 * fez e se foi concluído; a entrega diz onde está o entregador.
 */
return new class extends Migration
{
    private const ACTIVE = "('assigned', 'at_store', 'picked_up', 'at_destination')";

    public function up(): void
    {
        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('courier_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('unassigned');

            $table->timestampTz('offered_at')->nullable();
            $table->timestampTz('assigned_at')->nullable();
            $table->timestampTz('arrived_store_at')->nullable();
            $table->timestampTz('picked_up_at')->nullable();
            $table->timestampTz('arrived_destination_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();

            // O cliente tem de ver o código, por isso fica cifrado (não em hash); a verificação compara em tempo constante.
            $table->text('code_encrypted')->nullable();
            $table->unsignedSmallInteger('code_attempts')->default(0);
            $table->timestampTz('code_locked_at')->nullable();
            $table->timestampTz('code_expires_at')->nullable();

            $table->string('failure_reason', 30)->nullable();
            $table->string('failure_note', 300)->nullable();
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
            $table->index('courier_id');
        });

        Schema::create('delivery_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained()->restrictOnDelete();
            $table->foreignId('courier_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('offered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('pending');
            $table->timestampTz('expires_at');
            $table->timestampTz('responded_at')->nullable();
            $table->timestampsTz();

            $table->index(['courier_id', 'status']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('courier_presence', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('is_online')->default(false);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestampTz('located_at')->nullable();
            $table->timestampTz('online_since')->nullable();
            $table->timestampsTz();
        });

        // Histórico curto de posições, apagado ao fim de 30 dias.
        Schema::create('courier_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('delivery_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->timestampTz('recorded_at');

            $table->index(['user_id', 'recorded_at']);
            $table->index('recorded_at');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $active = self::ACTIVE;

        DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_status_check CHECK (status IN ('unassigned', 'offered', 'assigned', 'at_store', 'picked_up', 'at_destination', 'delivered', 'failed', 'cancelled'))");
        DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_courier_check CHECK (status NOT IN ('assigned', 'at_store', 'picked_up', 'at_destination', 'delivered') OR courier_id IS NOT NULL)");
        DB::statement('ALTER TABLE deliveries ADD CONSTRAINT deliveries_attempts_check CHECK (code_attempts BETWEEN 0 AND 5)');
        DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_failure_check CHECK (status <> 'failed' OR failure_reason IS NOT NULL)");
        DB::statement("ALTER TABLE deliveries ADD CONSTRAINT deliveries_failure_reason_check CHECK (failure_reason IS NULL OR failure_reason IN ('customer_absent', 'wrong_address', 'customer_refused', 'other'))");

        // Um pedido tem no máximo uma entrega em curso (não terminada).
        DB::statement("CREATE UNIQUE INDEX deliveries_one_open_per_order ON deliveries (order_id) WHERE status NOT IN ('delivered', 'failed', 'cancelled')");
        // No MVP, um entregador só tem uma entrega activa de cada vez.
        DB::statement("CREATE UNIQUE INDEX deliveries_one_active_per_courier ON deliveries (courier_id) WHERE status IN {$active}");

        DB::statement("ALTER TABLE delivery_offers ADD CONSTRAINT delivery_offers_status_check CHECK (status IN ('pending', 'accepted', 'declined', 'expired', 'cancelled'))");
        // Uma só oferta pendente por entrega.
        DB::statement("CREATE UNIQUE INDEX delivery_offers_one_pending ON delivery_offers (delivery_id) WHERE status = 'pending'");

        DB::statement('ALTER TABLE courier_presence ADD CONSTRAINT courier_presence_lat_check CHECK (latitude IS NULL OR latitude BETWEEN -90 AND 90)');
        DB::statement('ALTER TABLE courier_presence ADD CONSTRAINT courier_presence_lng_check CHECK (longitude IS NULL OR longitude BETWEEN -180 AND 180)');
        DB::statement('ALTER TABLE courier_locations ADD CONSTRAINT courier_locations_lat_check CHECK (latitude BETWEEN -90 AND 90)');
        DB::statement('ALTER TABLE courier_locations ADD CONSTRAINT courier_locations_lng_check CHECK (longitude BETWEEN -180 AND 180)');
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_locations');
        Schema::dropIfExists('courier_presence');
        Schema::dropIfExists('delivery_offers');
        Schema::dropIfExists('deliveries');
    }
};
