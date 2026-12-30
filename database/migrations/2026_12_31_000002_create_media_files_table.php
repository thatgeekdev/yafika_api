<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fotos guardadas na própria base de dados (perfil, logótipos, produtos), já reduzidas.
 * Servem-se por uma rota nossa, com cache longo. Evita depender de um servidor de objectos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_files', function (Blueprint $table) {
            $table->id();
            $table->string('hash', 64)->index();
            $table->string('mime', 40);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unsignedInteger('size_bytes');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        DB::statement('ALTER TABLE media_files ADD COLUMN data bytea NOT NULL');
        DB::statement("ALTER TABLE media_files ADD CONSTRAINT media_files_mime_check CHECK (mime IN ('image/webp', 'image/jpeg'))");
        DB::statement('ALTER TABLE media_files ADD CONSTRAINT media_files_size_check CHECK (size_bytes > 0 AND size_bytes <= 2097152)');

        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar_path', 60)->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('avatar_path');
        });

        Schema::dropIfExists('media_files');
    }
};
