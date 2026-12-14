<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Razão financeiro: lançamentos de partida dobrada que nunca se editam nem
 * se apagam (trigger). Corrige-se com lançamentos compensatórios.
 *
 * Cada lançamento pertence a um grupo; num grupo a soma dos débitos é igual à
 * dos créditos (verificado pela base de dados no fim da transacção).
 *
 * Proposta técnica: o desenho contabilístico final deve ser validado por um
 * profissional competente (docs/09, secção 9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->ulid('group_id');
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('entry_type', 32);
            // customer | store | courier | yafika | provider
            $table->string('account_type', 16);
            // Loja ou utilizador a que a conta pertence; nulo para a Yafika e para o fornecedor.
            $table->unsignedBigInteger('account_id')->nullable();
            $table->string('direction', 6);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('MZN');
            $table->string('description', 200)->nullable();
            $table->timestampTz('created_at');

            $table->index('group_id');
            $table->index(['order_id', 'entry_type']);
            $table->index(['account_type', 'account_id']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_direction_check CHECK (direction IN ('debit', 'credit'))");
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_account_type_check CHECK (account_type IN ('customer', 'store', 'courier', 'yafika', 'provider'))");
        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT ledger_amount_check CHECK (amount_minor > 0)');
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_account_id_check CHECK ((account_type IN ('yafika', 'provider') AND account_id IS NULL) OR (account_type IN ('customer', 'store', 'courier') AND account_id IS NOT NULL))");
        // Uma só vez por pedido: o lançamento de pedido concluído (um único débito do cliente).
        DB::statement("CREATE UNIQUE INDEX ledger_order_completed_once ON ledger_entries (order_id) WHERE entry_type = 'order_completed' AND direction = 'debit'");
        DB::statement("CREATE UNIQUE INDEX ledger_order_reversed_once ON ledger_entries (order_id) WHERE entry_type = 'order_reversed' AND direction = 'credit' AND account_type = 'customer'");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION ledger_entries_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'O razão financeiro só se acrescenta: corrija com um lançamento compensatório.';
            END;
            $$ LANGUAGE plpgsql
        SQL);
        DB::statement('CREATE TRIGGER ledger_entries_immutable BEFORE UPDATE OR DELETE ON ledger_entries FOR EACH ROW EXECUTE FUNCTION ledger_entries_immutable()');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION ledger_group_balanced() RETURNS trigger AS $$
            DECLARE
                debits numeric;
                credits numeric;
            BEGIN
                SELECT COALESCE(SUM(amount_minor) FILTER (WHERE direction = 'debit'), 0),
                       COALESCE(SUM(amount_minor) FILTER (WHERE direction = 'credit'), 0)
                  INTO debits, credits
                  FROM ledger_entries WHERE group_id = NEW.group_id;
                IF debits <> credits THEN
                    RAISE EXCEPTION 'Lançamento desequilibrado no grupo %: débitos % <> créditos %', NEW.group_id, debits, credits;
                END IF;
                RETURN NULL;
            END;
            $$ LANGUAGE plpgsql
        SQL);
        // Verifica no fim da transacção, quando todas as linhas do grupo já lá estão.
        DB::statement('CREATE CONSTRAINT TRIGGER ledger_group_balanced AFTER INSERT ON ledger_entries DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION ledger_group_balanced()');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS ledger_group_balanced ON ledger_entries');
            DB::statement('DROP TRIGGER IF EXISTS ledger_entries_immutable ON ledger_entries');
            DB::statement('DROP FUNCTION IF EXISTS ledger_group_balanced()');
            DB::statement('DROP FUNCTION IF EXISTS ledger_entries_immutable()');
        }
        Schema::dropIfExists('ledger_entries');
    }
};
