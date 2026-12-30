<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cotação: fotografia do que o cliente vai pagar (itens, tarifa e total), com
 * preços copiados no momento e validade curta. O pedido usa esta cotação e
 * nunca os preços enviados pela app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_quotes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('address_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('delivery_pricing_rule_id')->constrained('delivery_pricing_rules')->restrictOnDelete();
            $table->char('currency', 3)->default('MZN');

            // Cópia da morada: apagar ou mudar a morada não altera cotações nem pedidos.
            $table->decimal('destination_latitude', 9, 6);
            $table->decimal('destination_longitude', 9, 6);
            $table->string('destination_neighborhood', 100);
            $table->string('destination_reference_point', 255);
            $table->string('destination_instructions', 300)->nullable();

            $table->unsignedInteger('distance_m');
            $table->json('items');
            $table->json('delivery_breakdown');
            $table->unsignedBigInteger('items_subtotal_minor');
            $table->unsignedBigInteger('delivery_fee_minor');
            $table->unsignedBigInteger('total_minor');
            $table->timestampTz('expires_at');
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('expires_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE delivery_quotes ADD CONSTRAINT delivery_quotes_total_check CHECK (total_minor = items_subtotal_minor + delivery_fee_minor)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_quotes');
    }
};
