<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Uma avaliação por pedido. A nota nunca se esconde; só o comentário pode ser ocultado pela equipa.
        Schema::create('ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('courier_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('store_rating');
            $table->unsignedSmallInteger('courier_rating')->nullable();
            $table->string('comment', 500)->nullable();
            $table->boolean('comment_hidden')->default(false);
            $table->foreignId('hidden_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('hidden_at')->nullable();
            $table->timestampTz('created_at');

            $table->index('store_id');
            $table->index('courier_id');
        });

        DB::statement('ALTER TABLE ratings ADD CONSTRAINT ratings_store_rating_check CHECK (store_rating BETWEEN 1 AND 5)');
        DB::statement('ALTER TABLE ratings ADD CONSTRAINT ratings_courier_rating_check CHECK (courier_rating IS NULL OR (courier_rating BETWEEN 1 AND 5 AND courier_id IS NOT NULL))');
        DB::statement('ALTER TABLE ratings ADD CONSTRAINT ratings_hidden_check CHECK (comment_hidden = (hidden_at IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('ratings');
    }
};
