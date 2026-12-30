<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The phone number (E.164) is the login identifier for customers and couriers.
 * Email becomes optional: the Yafika team still signs in to the admin panel
 * with email, but most customers in Beira will not give one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 16)->nullable()->unique()->after('name');
            $table->timestamp('phone_verified_at')->nullable()->after('phone');
            $table->string('status', 16)->default('active')->index()->after('password');
            $table->timestamp('last_login_at')->nullable()->after('status');
            $table->string('email')->nullable()->change();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('pending', 'active', 'suspended'))");
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_phone_format_check CHECK (phone IS NULL OR phone ~ '^\\+258[0-9]{9}$')");
            // Every account must be reachable by at least one identifier.
            DB::statement('ALTER TABLE users ADD CONSTRAINT users_identifier_check CHECK (phone IS NOT NULL OR email IS NOT NULL)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_identifier_check');
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_phone_format_check');
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_status_check');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropIndex(['status']);
            $table->dropColumn(['phone', 'phone_verified_at', 'status', 'last_login_at']);
        });
    }
};
