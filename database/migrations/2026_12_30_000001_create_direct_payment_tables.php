<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pagamento directo: os produtos pagam-se à loja (M-Pesa, confirmado pela loja) e a
 * entrega paga-se em numerário ao entregador. Cada parte tem o seu comprovativo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            $table->string('mpesa_number', 20)->nullable()->after('phone');
            $table->string('mpesa_holder', 120)->nullable()->after('mpesa_number');
        });

        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_payment_method_check');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_method_check CHECK (payment_method IN ('cash','mpesa','direct'))");

        Schema::create('payment_parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('payee_type', 16);
            $table->unsignedBigInteger('payee_id')->nullable();
            $table->string('method', 16);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('MZN');
            $table->string('status', 16)->default('pending');
            $table->string('reference', 40)->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rejection_note', 200)->nullable();
            $table->timestampsTz();

            $table->unique(['order_id', 'kind']);
            $table->index('reference');
        });
        DB::statement("ALTER TABLE payment_parts ADD CONSTRAINT payment_parts_kind_check CHECK (kind IN ('products','delivery'))");
        DB::statement("ALTER TABLE payment_parts ADD CONSTRAINT payment_parts_status_check CHECK (status IN ('pending','submitted','confirmed','rejected'))");
        DB::statement("ALTER TABLE payment_parts ADD CONSTRAINT payment_parts_method_check CHECK (method IN ('mpesa','cash'))");
        DB::statement('ALTER TABLE payment_parts ADD CONSTRAINT payment_parts_amount_check CHECK (amount_minor > 0)');

        DB::statement('CREATE SEQUENCE IF NOT EXISTS receipt_number_seq START 1');

        Schema::create('receipts', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 24)->unique();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_part_id')->unique()->constrained('payment_parts')->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('order_number', 32);
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->string('payer_name', 150);
            $table->string('payer_phone', 24)->nullable();
            $table->string('payee_name', 150);
            $table->string('payee_phone', 24)->nullable();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('method', 16);
            $table->string('reference', 40)->nullable();
            $table->json('lines')->nullable();
            $table->timestampTz('issued_at');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->index('store_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
        DB::statement('DROP SEQUENCE IF EXISTS receipt_number_seq');
        Schema::dropIfExists('payment_parts');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_payment_method_check');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_method_check CHECK (payment_method IN ('cash','mpesa'))");
        Schema::table('stores', function (Blueprint $table): void {
            $table->dropColumn(['mpesa_number', 'mpesa_holder']);
        });
    }
};
