<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('category', 24);
            $table->string('description', 1000);
            $table->string('status', 12)->default('open');
            // O que se respondeu ao cliente ao fechar.
            $table->string('resolution', 1000)->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
            $table->index(['order_id']);
            $table->index(['user_id', 'created_at']);
        });

        // Notas internas: só a equipa as vê; acrescentam-se, não se editam.
        Schema::create('support_ticket_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('support_tickets')->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('body', 1000);
            $table->timestampTz('created_at');

            $table->index('ticket_id');
        });

        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_status_check CHECK (status IN ('open', 'in_progress', 'resolved', 'closed'))");
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_category_check CHECK (category IN ('missing_item', 'wrong_item', 'late', 'quality', 'courier', 'payment', 'other'))");
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_resolved_check CHECK ((status IN ('resolved', 'closed')) = (resolved_at IS NOT NULL))");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION support_ticket_notes_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'As notas internas só se acrescentam.';
            END;
            $$ LANGUAGE plpgsql
        SQL);

        DB::statement('CREATE TRIGGER support_ticket_notes_immutable BEFORE UPDATE OR DELETE ON support_ticket_notes FOR EACH ROW EXECUTE FUNCTION support_ticket_notes_immutable()');
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_notes');
        Schema::dropIfExists('support_tickets');
        DB::statement('DROP FUNCTION IF EXISTS support_ticket_notes_immutable()');
    }
};
