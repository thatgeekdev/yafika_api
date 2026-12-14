<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Entregas de numerário: quanto o entregador entregou à Yafika. Só se acrescenta;
        // um erro corrige-se com outro registo (valor negativo não existe: usa-se `reversal_of_id`).
        Schema::create('cash_remittances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courier_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('MZN');
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('cash_remittances')->restrictOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestampTz('created_at');

            $table->index(['courier_id', 'created_at']);
        });

        DB::statement('ALTER TABLE cash_remittances ADD CONSTRAINT cash_remittances_amount_check CHECK (amount_minor > 0)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION cash_remittances_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Os registos de numerário não se alteram nem se apagam.';
            END;
            $$ LANGUAGE plpgsql
        SQL);

        DB::statement('CREATE TRIGGER cash_remittances_no_update BEFORE UPDATE OR DELETE ON cash_remittances FOR EACH ROW EXECUTE FUNCTION cash_remittances_immutable()');
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_remittances');
        DB::statement('DROP FUNCTION IF EXISTS cash_remittances_immutable()');
    }
};
