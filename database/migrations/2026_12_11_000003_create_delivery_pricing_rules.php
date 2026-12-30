<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Regras de tarifa de entrega, versionadas. Nenhum valor comercial vive no
 * código: tudo vem desta tabela. Uma regra publicada nunca é editada nem
 * apagada (trigger); para mudar valores cria-se uma versão nova.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version')->unique();
            $table->string('status', 16)->default('draft');
            $table->char('currency', 3)->default('MZN');
            $table->unsignedBigInteger('base_fee_minor');
            $table->unsignedBigInteger('per_km_minor');
            // Factor de correcção da distância em pontos-base: 13000 = ×1,30.
            $table->unsignedInteger('distance_factor_bps');
            $table->unsignedBigInteger('min_fee_minor');
            $table->unsignedBigInteger('max_fee_minor');
            // Parte da tarifa que vai para o entregador, em pontos-base.
            $table->unsignedSmallInteger('courier_share_bps');
            $table->timestampTz('valid_from')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'valid_from']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("ALTER TABLE delivery_pricing_rules ADD CONSTRAINT dpr_status_check CHECK (status IN ('draft', 'published'))");
        DB::statement('ALTER TABLE delivery_pricing_rules ADD CONSTRAINT dpr_min_max_check CHECK (min_fee_minor <= max_fee_minor)');
        DB::statement('ALTER TABLE delivery_pricing_rules ADD CONSTRAINT dpr_factor_check CHECK (distance_factor_bps BETWEEN 10000 AND 50000)');
        DB::statement('ALTER TABLE delivery_pricing_rules ADD CONSTRAINT dpr_share_check CHECK (courier_share_bps BETWEEN 0 AND 10000)');
        DB::statement("ALTER TABLE delivery_pricing_rules ADD CONSTRAINT dpr_published_check CHECK (status = 'draft' OR (valid_from IS NOT NULL AND published_at IS NOT NULL))");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION dpr_block_published_changes() RETURNS trigger AS $$
            BEGIN
                IF OLD.status = 'published' THEN
                    RAISE EXCEPTION 'Uma regra de tarifa publicada não pode ser alterada nem apagada; crie uma nova versão.';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        SQL);
        DB::statement('CREATE TRIGGER dpr_block_published_changes BEFORE UPDATE OR DELETE ON delivery_pricing_rules FOR EACH ROW EXECUTE FUNCTION dpr_block_published_changes()');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS dpr_block_published_changes ON delivery_pricing_rules');
            DB::statement('DROP FUNCTION IF EXISTS dpr_block_published_changes()');
        }
        Schema::dropIfExists('delivery_pricing_rules');
    }
};
