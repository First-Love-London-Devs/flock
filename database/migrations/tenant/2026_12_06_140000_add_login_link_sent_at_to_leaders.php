<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When an Overseer last emailed a leader a login link. The Leaders tab shows
 * it ("Link sent 10:42"), and it holds sending to one link per leader per day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leaders', function (Blueprint $table) {
            $table->timestamp('login_link_sent_at')->nullable()->after('last_login_at');
        });
    }

    public function down(): void
    {
        Schema::table('leaders', function (Blueprint $table) {
            $table->dropColumn('login_link_sent_at');
        });
    }
};
