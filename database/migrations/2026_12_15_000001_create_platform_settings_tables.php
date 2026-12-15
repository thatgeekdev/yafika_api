<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Valor actual de cada configuração editável. Sem linha, vale o valor por omissão do ficheiro de configuração.
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->jsonb('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        // Histórico: quem mudou o quê, de quanto para quanto, e porquê. Só se acrescenta.
        Schema::create('platform_setting_changes', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80);
            $table->jsonb('old_value')->nullable();
            $table->jsonb('new_value')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->timestampTz('created_at');

            $table->index(['key', 'id']);
        });

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION platform_setting_changes_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'O histórico das configurações não se altera nem se apaga.';
            END;
            $$ LANGUAGE plpgsql
        SQL);

        DB::statement('CREATE TRIGGER platform_setting_changes_no_update BEFORE UPDATE OR DELETE ON platform_setting_changes FOR EACH ROW EXECUTE FUNCTION platform_setting_changes_immutable()');
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_setting_changes');
        Schema::dropIfExists('platform_settings');
        DB::statement('DROP FUNCTION IF EXISTS platform_setting_changes_immutable()');
    }
};
