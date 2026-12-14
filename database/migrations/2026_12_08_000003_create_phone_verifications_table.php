<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per code sent by SMS. The code itself is never stored, only an HMAC
 * of it. Rows are kept for rate limiting and auditing and can be pruned later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phone_verifications', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 16);
            $table->string('purpose', 32);
            $table->string('code_hash', 64);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['phone', 'purpose', 'created_at']);
            $table->index(['phone', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE phone_verifications ADD CONSTRAINT phone_verifications_purpose_check CHECK (purpose IN ('register', 'reset_password'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_verifications');
    }
};
