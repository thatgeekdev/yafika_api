<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pedidos. Três estados separados (pedido, pagamento, entrega); aqui ficam o
 * do pedido e o do pagamento. Tudo o que o cliente pagou fica copiado no
 * momento do pedido: mudar um preço, uma morada ou uma tarifa depois não
 * altera pedidos antigos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            // Número legível derivado do id: YF-000123. Não se edita.
            $table->string('number', 16)->storedAs("'YF-' || lpad(id::text, 6, '0')")->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            // Uma cotação gera no máximo um pedido (protecção contra pedidos em paralelo).
            $table->foreignUlid('delivery_quote_id')->unique()->constrained('delivery_quotes')->restrictOnDelete();
            $table->foreignId('delivery_pricing_rule_id')->constrained('delivery_pricing_rules')->restrictOnDelete();

            $table->string('status', 24);
            $table->string('payment_status', 24);
            $table->string('payment_method', 16);
            $table->char('currency', 3)->default('MZN');

            $table->unsignedBigInteger('items_subtotal_minor');
            $table->unsignedBigInteger('delivery_fee_minor');
            $table->unsignedBigInteger('total_minor');

            // Divisão copiada no momento do pedido. A comissão do parceiro pode não estar definida
            // (decisão comercial pendente): nesse caso ficam nulos e a liquidação espera por ela.
            $table->unsignedSmallInteger('commission_bps')->nullable();
            $table->unsignedBigInteger('commission_minor')->nullable();
            $table->unsignedBigInteger('store_amount_minor')->nullable();
            $table->unsignedBigInteger('courier_amount_minor');

            // Cópia da morada de entrega.
            $table->decimal('destination_latitude', 9, 6);
            $table->decimal('destination_longitude', 9, 6);
            $table->string('destination_neighborhood', 100);
            $table->string('destination_reference_point', 255);
            $table->string('destination_instructions', 300)->nullable();
            $table->unsignedInteger('distance_m');

            $table->string('customer_notes', 300)->nullable();
            $table->unsignedSmallInteger('estimated_prep_minutes')->nullable();

            // Idempotência: a mesma chave do mesmo cliente devolve o mesmo pedido.
            $table->string('idempotency_key', 80);
            $table->char('request_hash', 64);

            $table->timestampTz('placed_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('ready_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key']);
            $table->index(['user_id', 'created_at']);
            $table->index(['store_id', 'status', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            // O produto pode ser apagado depois; o pedido guarda o nome e o preço.
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('base_price_minor');
            $table->json('options');
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedBigInteger('line_total_minor');
            $table->timestamps();

            $table->index('order_id');
        });

        Schema::create('order_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('actor_type', 16);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 300)->nullable();
            $table->timestampTz('created_at');

            $table->index(['order_id', 'id']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $in = static fn (array $values): string => "('".implode("', '", $values)."')";

        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (status IN '.$in(OrderStatus::values()).')');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_payment_status_check CHECK (payment_status IN '.$in(PaymentStatus::values()).')');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_payment_method_check CHECK (payment_method IN '.$in(PaymentMethod::values()).')');
        // PostgreSQL ignora "unsigned": os valores não negativos garantem-se aqui.
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_amounts_check CHECK (items_subtotal_minor >= 0 AND delivery_fee_minor >= 0 AND total_minor >= 0 AND courier_amount_minor >= 0 AND (commission_minor IS NULL OR commission_minor >= 0) AND (store_amount_minor IS NULL OR store_amount_minor >= 0))');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_total_check CHECK (total_minor = items_subtotal_minor + delivery_fee_minor)');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_commission_bps_check CHECK (commission_bps IS NULL OR commission_bps BETWEEN 0 AND 10000)');
        // Ou a comissão está toda definida (e a loja recebe o subtotal menos a comissão) ou não está nenhuma parte.
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_commission_split_check CHECK ((commission_bps IS NULL AND commission_minor IS NULL AND store_amount_minor IS NULL) OR (commission_bps IS NOT NULL AND commission_minor IS NOT NULL AND store_amount_minor IS NOT NULL AND commission_minor + store_amount_minor = items_subtotal_minor))');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_courier_amount_check CHECK (courier_amount_minor <= delivery_fee_minor)');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_destination_check CHECK (destination_latitude BETWEEN -90 AND 90 AND destination_longitude BETWEEN -180 AND 180)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_amounts_check CHECK (base_price_minor >= 0 AND unit_price_minor >= 0 AND line_total_minor >= 0)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_quantity_check CHECK (quantity >= 1)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_line_total_check CHECK (line_total_minor = unit_price_minor * quantity)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_unit_price_check CHECK (unit_price_minor >= base_price_minor)');
        DB::statement('ALTER TABLE order_status_history ADD CONSTRAINT osh_to_status_check CHECK (to_status IN '.$in(OrderStatus::values()).')');
        DB::statement("ALTER TABLE order_status_history ADD CONSTRAINT osh_actor_type_check CHECK (actor_type IN ('customer', 'partner', 'operator', 'system'))");

        // O histórico só cresce: nem editar nem apagar.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION order_status_history_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'O histórico de estados do pedido não pode ser alterado nem apagado.';
            END;
            $$ LANGUAGE plpgsql
        SQL);
        DB::statement('CREATE TRIGGER order_status_history_immutable BEFORE UPDATE OR DELETE ON order_status_history FOR EACH ROW EXECUTE FUNCTION order_status_history_immutable()');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS order_status_history_immutable ON order_status_history');
            DB::statement('DROP FUNCTION IF EXISTS order_status_history_immutable()');
        }
        Schema::dropIfExists('order_status_history');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
