<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Comissões que as lojas pagam à Yafika nos pedidos de pagamento directo
 * (a loja recebeu o dinheiro todo do cliente, por isso deve a comissão).
 *
 * Só se acrescenta: um recebimento errado corrige-se com um estorno que aponta
 * para ele, nunca editando nem apagando.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            // payment: a loja pagou à Yafika | reversal: estorno de um pagamento registado por engano
            $table->string('kind', 10)->default('payment');
            $table->foreignId('reverses_id')->nullable()->constrained('commission_payments')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('MZN');
            $table->string('method', 16);
            $table->string('reference', 80)->nullable();
            $table->string('note', 300)->nullable();
            $table->timestampTz('paid_at');
            $table->foreignId('registered_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at');

            $table->index(['store_id', 'kind']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE commission_payments ADD CONSTRAINT commission_payments_amount_check CHECK (amount_minor > 0)');
        DB::statement("ALTER TABLE commission_payments ADD CONSTRAINT commission_payments_kind_check CHECK (kind IN ('payment', 'reversal'))");
        DB::statement("ALTER TABLE commission_payments ADD CONSTRAINT commission_payments_method_check CHECK (method IN ('mpesa', 'transfer', 'cash'))");
        DB::statement("ALTER TABLE commission_payments ADD CONSTRAINT commission_payments_reversal_check CHECK ((kind = 'reversal' AND reverses_id IS NOT NULL) OR (kind = 'payment' AND reverses_id IS NULL))");
        // Um pagamento só se estorna uma vez, e a mesma referência não entra duas vezes na mesma loja.
        DB::statement("CREATE UNIQUE INDEX commission_payments_reversed_once ON commission_payments (reverses_id) WHERE kind = 'reversal'");
        DB::statement("CREATE UNIQUE INDEX commission_payments_reference_once ON commission_payments (store_id, reference) WHERE kind = 'payment' AND reference IS NOT NULL");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION commission_payments_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Os recebimentos de comissões só se acrescentam: corrija com um estorno.';
            END;
            $$ LANGUAGE plpgsql
        SQL);
        DB::statement('CREATE TRIGGER commission_payments_immutable BEFORE UPDATE OR DELETE ON commission_payments FOR EACH ROW EXECUTE FUNCTION commission_payments_immutable()');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS commission_payments_immutable ON commission_payments');
            DB::statement('DROP FUNCTION IF EXISTS commission_payments_immutable()');
        }

        Schema::dropIfExists('commission_payments');
    }
};
