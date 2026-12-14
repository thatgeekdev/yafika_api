<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * O PostgreSQL ignora "unsigned" do Laravel: as colunas em centavos aceitavam
 * negativos. Acrescenta as restrições às tabelas já criadas (regras de tarifa
 * e cotações). Tabelas novas trazem as suas próprias restrições.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE delivery_pricing_rules ADD CONSTRAINT dpr_amounts_check CHECK (base_fee_minor >= 0 AND per_km_minor >= 0 AND min_fee_minor >= 0 AND max_fee_minor >= 0 AND distance_factor_bps >= 0 AND courier_share_bps >= 0)');
        DB::statement('ALTER TABLE delivery_quotes ADD CONSTRAINT delivery_quotes_amounts_check CHECK (items_subtotal_minor >= 0 AND delivery_fee_minor >= 0 AND total_minor >= 0 AND distance_m >= 0)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE delivery_quotes DROP CONSTRAINT IF EXISTS delivery_quotes_amounts_check');
        DB::statement('ALTER TABLE delivery_pricing_rules DROP CONSTRAINT IF EXISTS dpr_amounts_check');
    }
};
