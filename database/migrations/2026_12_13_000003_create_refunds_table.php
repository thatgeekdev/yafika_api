<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('MZN');
            $table->string('status', 16)->default('pending');
            $table->string('reason', 300);
            $table->string('idempotency_key', 80);
            $table->string('request_hash', 64);
            $table->string('provider_reference', 120)->nullable();
            $table->string('failure_code', 60)->nullable();
            $table->timestampsTz();

            $table->unique(['payment_id', 'idempotency_key']);
            $table->index(['order_id', 'status']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_status_check CHECK (status IN ('pending', 'succeeded', 'failed'))");
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_amount_check CHECK (amount_minor > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
