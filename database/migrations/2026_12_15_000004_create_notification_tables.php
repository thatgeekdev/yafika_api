<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Um token por dispositivo. Se o telemóvel mudar de conta, o token passa para a nova.
        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token', 512)->unique();
            $table->string('platform', 8);
            $table->timestampTz('last_used_at');
            $table->timestampsTz();

            $table->index('user_id');
        });

        // Central de notificações do utilizador (o push é só o aviso; isto é o registo).
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('title', 100);
            $table->string('body', 300);
            $table->jsonb('data')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at');

            $table->index(['user_id', 'created_at']);
        });

        DB::statement("ALTER TABLE device_tokens ADD CONSTRAINT device_tokens_platform_check CHECK (platform IN ('android', 'ios'))");
        // Índice parcial para a contagem de não lidas.
        DB::statement('CREATE INDEX user_notifications_unread ON user_notifications (user_id) WHERE read_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
        Schema::dropIfExists('device_tokens');
    }
};
