<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo: categorias globais (Restaurantes, Mercearia…), secções do menu de
 * cada loja, produtos e opções (tamanho, extras).
 *
 * Dinheiro em centavos inteiros (price_minor) com moeda; nunca negativo.
 * Um produto pertence sempre a uma loja e só pode estar numa secção dessa
 * mesma loja (chave estrangeira composta).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 80)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('category_store', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->primary(['category_id', 'store_id']);
            $table->index('store_id');
        });

        Schema::create('store_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            // Alvo da chave estrangeira composta de products.
            $table->unique(['id', 'store_id']);
            $table->index(['store_id', 'sort_order']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('store_category_id')->nullable();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->bigInteger('price_minor');
            $table->char('currency', 3)->default('MZN');
            $table->string('image_path')->nullable();
            $table->boolean('is_available')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['store_id', 'is_available']);
            $table->index(['store_id', 'store_category_id', 'sort_order']);
        });

        Schema::create('option_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('min_select')->default(0);
            $table->unsignedSmallInteger('max_select')->default(1);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'sort_order']);
        });

        Schema::create('options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('option_group_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->bigInteger('price_delta_minor')->default(0);
            $table->boolean('is_available')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['option_group_id', 'sort_order']);
        });

        if (DB::getDriverName() === 'pgsql') {
            // Secção da mesma loja: (secção, loja) tem de existir em store_categories.
            // Se a secção for apagada, o produto fica sem secção (só esta coluna volta a nulo).
            DB::statement('ALTER TABLE products ADD CONSTRAINT products_store_category_fk FOREIGN KEY (store_category_id, store_id) REFERENCES store_categories (id, store_id) ON DELETE SET NULL (store_category_id)');
            DB::statement('ALTER TABLE products ADD CONSTRAINT products_price_check CHECK (price_minor >= 0)');
            DB::statement("ALTER TABLE products ADD CONSTRAINT products_currency_check CHECK (currency ~ '^[A-Z]{3}$')");
            DB::statement('ALTER TABLE option_groups ADD CONSTRAINT option_groups_select_check CHECK (min_select <= max_select AND max_select >= 1)');
            // Acréscimo de preço: zero ou positivo.
            DB::statement('ALTER TABLE options ADD CONSTRAINT options_price_delta_check CHECK (price_delta_minor >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('options');
        Schema::dropIfExists('option_groups');
        Schema::dropIfExists('products');
        Schema::dropIfExists('store_categories');
        Schema::dropIfExists('category_store');
        Schema::dropIfExists('categories');
    }
};
