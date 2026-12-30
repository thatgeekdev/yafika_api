<?php

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethod;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tentativas de pagamento e eventos dos fornecedores.
 *
 * - Cada linha de `payments` é uma tentativa; um pedido pode ter várias (falhou, tenta de novo),
 *   mas só uma em curso e só uma paga.
 * - `payment_events` guarda o que o fornecedor enviou, uma só vez (único por fornecedor + id do evento),
 *   sem dados sensíveis, e diz se a autenticidade foi verificada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('method', 16);
            $table->string('provider', 32);
            // Referência do fornecedor: única por fornecedor quando existe.
            $table->string('provider_reference', 100)->nullable();
            $table->string('idempotency_key', 80)->nullable();
            $table->char('request_hash', 64)->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('MZN');
            $table->string('status', 16);
            // Telefone mascarado (+258 84 *** 4567): nunca o número completo.
            $table->string('payer_hint', 24)->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('last_checked_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_reference']);
            $table->unique(['order_id', 'idempotency_key']);
            $table->index(['order_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('provider', 32);
            $table->string('provider_event_id', 100);
            $table->string('type', 64);
            $table->json('payload');
            $table->boolean('authentic');
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();
            $table->string('outcome', 64)->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_event_id']);
            $table->index('payment_id');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $in = static fn (array $values): string => "('".implode("', '", $values)."')";

        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN '.$in(PaymentAttemptStatus::values()).')');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IN '.$in(PaymentMethod::values()).')');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount_minor >= 0)');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_paid_at_check CHECK (status <> 'paid' OR paid_at IS NOT NULL)");
        // No máximo uma tentativa em curso por pedido, e uma só paga: nunca se cobra duas vezes.
        DB::statement("CREATE UNIQUE INDEX payments_one_open_per_order ON payments (order_id) WHERE status IN ('created', 'pending')");
        DB::statement("CREATE UNIQUE INDEX payments_one_paid_per_order ON payments (order_id) WHERE status = 'paid'");
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
    }
};
