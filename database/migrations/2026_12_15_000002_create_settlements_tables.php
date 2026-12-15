<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lote semanal de pagamentos a lojas ou a entregadores, gerado a partir do razão.
        Schema::create('settlement_batches', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 12)->default('generated');
            $table->char('currency', 3)->default('MZN');
            $table->foreignId('generated_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('generated_at');
            $table->foreignId('paid_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('paid_at')->nullable();
            $table->string('payment_reference', 100)->nullable();

            $table->unique(['kind', 'period_start']);
        });

        Schema::create('settlement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('settlement_batches')->restrictOnDelete();
            // store | courier
            $table->string('account_type', 10);
            $table->unsignedBigInteger('account_id');
            $table->unsignedInteger('orders_count')->default(0);
            // Vendas da loja e comissão retida (zero nos entregadores).
            $table->bigInteger('sales_minor')->default(0);
            $table->bigInteger('commission_minor')->default(0);
            // O que o razão credita à conta neste período, o numerário descontado e o que se paga.
            $table->bigInteger('gross_minor');
            $table->bigInteger('cash_deducted_minor')->default(0);
            $table->bigInteger('net_minor');

            $table->unique(['batch_id', 'account_type', 'account_id']);
            $table->index(['account_type', 'account_id']);
        });

        // Cada lançamento do razão entra em, no máximo, um lote de cada tipo.
        Schema::create('settlement_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('settlement_batches')->restrictOnDelete();
            $table->string('kind', 10);
            $table->foreignId('ledger_entry_id')->constrained('ledger_entries')->restrictOnDelete();

            $table->unique(['kind', 'ledger_entry_id']);
        });

        DB::statement("ALTER TABLE settlement_batches ADD CONSTRAINT settlement_batches_kind_check CHECK (kind IN ('store', 'courier'))");
        DB::statement("ALTER TABLE settlement_batches ADD CONSTRAINT settlement_batches_status_check CHECK (status IN ('generated', 'paid'))");
        DB::statement('ALTER TABLE settlement_batches ADD CONSTRAINT settlement_batches_period_check CHECK (period_end >= period_start)');
        DB::statement("ALTER TABLE settlement_batches ADD CONSTRAINT settlement_batches_paid_check CHECK ((status = 'paid') = (paid_at IS NOT NULL AND paid_by IS NOT NULL AND payment_reference IS NOT NULL))");
        DB::statement("ALTER TABLE settlement_lines ADD CONSTRAINT settlement_lines_account_check CHECK (account_type IN ('store', 'courier'))");
        DB::statement('ALTER TABLE settlement_lines ADD CONSTRAINT settlement_lines_cash_check CHECK (cash_deducted_minor >= 0 AND net_minor = gross_minor - cash_deducted_minor)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION settlement_rows_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'As linhas de uma liquidação não se alteram nem se apagam.';
            END;
            $$ LANGUAGE plpgsql
        SQL);

        DB::statement('CREATE TRIGGER settlement_lines_immutable BEFORE UPDATE OR DELETE ON settlement_lines FOR EACH ROW EXECUTE FUNCTION settlement_rows_immutable()');
        DB::statement('CREATE TRIGGER settlement_entries_immutable BEFORE UPDATE OR DELETE ON settlement_entries FOR EACH ROW EXECUTE FUNCTION settlement_rows_immutable()');

        // O lote só muda uma vez: de gerado a pago, com a referência da transferência. Nunca se apaga.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION settlement_batches_guard() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Um lote de liquidação não se apaga.';
                END IF;

                IF OLD.status = 'paid'
                   OR NEW.kind <> OLD.kind OR NEW.period_start <> OLD.period_start OR NEW.period_end <> OLD.period_end
                   OR NEW.currency <> OLD.currency OR NEW.generated_by <> OLD.generated_by OR NEW.generated_at <> OLD.generated_at THEN
                    RAISE EXCEPTION 'Um lote fechado não se altera: só pode ser marcado como pago uma vez.';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        SQL);

        DB::statement('CREATE TRIGGER settlement_batches_guard BEFORE UPDATE OR DELETE ON settlement_batches FOR EACH ROW EXECUTE FUNCTION settlement_batches_guard()');
    }

    public function down(): void
    {
        Schema::dropIfExists('settlement_entries');
        Schema::dropIfExists('settlement_lines');
        Schema::dropIfExists('settlement_batches');
        DB::statement('DROP FUNCTION IF EXISTS settlement_rows_immutable()');
        DB::statement('DROP FUNCTION IF EXISTS settlement_batches_guard()');
    }
};
