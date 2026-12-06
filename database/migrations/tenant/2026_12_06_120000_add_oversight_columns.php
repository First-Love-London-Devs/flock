<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Overseer: a panel login that watches every church in the tenant and
 * can make a short list of fixes, and nothing else.
 *
 * users.is_overseer turns it on (flock:overseer). leaders.last_login_at lets
 * the Oversight page tell "has never signed in" from "signed in and logged
 * out", which the tokens table alone cannot: logging out deletes the token.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_overseer')->default(false)->after('scope_group_id');
        });

        Schema::table('leaders', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_overseer');
        });

        Schema::table('leaders', function (Blueprint $table) {
            $table->dropColumn('last_login_at');
        });
    }
};
