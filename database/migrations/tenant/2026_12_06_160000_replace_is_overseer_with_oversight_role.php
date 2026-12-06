<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two oversight roles instead of one on/off switch.
 *
 *   'oversight' : the zone-wide role (every church in the tenant), what
 *                 users.is_overseer used to mean. Set by flock:oversight.
 *   'overseer'  : a bishop, the same pages and fixes but only for the
 *                 churches under their scope_group_id. Set by flock:overseer.
 *   null        : neither.
 *
 * Existing is_overseer logins become 'oversight', so they keep working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('oversight_role', 20)->nullable()->after('scope_group_id');
        });

        DB::table('users')->where('is_overseer', true)->update(['oversight_role' => 'oversight']);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_overseer');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_overseer')->default(false)->after('scope_group_id');
        });

        // Only the zone-wide role existed before. A bishop has no equivalent,
        // so they go back to being a plain (scoped) admin.
        DB::table('users')->where('oversight_role', 'oversight')->update(['is_overseer' => true]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('oversight_role');
        });
    }
};
