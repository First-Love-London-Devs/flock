<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Room for registrations brought in from an earlier form (benmp:import):
 *  - partner_status may be empty, because the earlier form never asked;
 *  - amount_as_typed keeps the amount exactly as the person wrote it
 *    ("30FR", "5.-") when that is more than a plain number;
 *  - import_ref marks where a row came from, so a re-run adds nothing.
 * Rows from the live form leave all three as they were.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('benmp_registrations', function (Blueprint $table) {
            $table->string('partner_status', 16)->nullable()->change();
            $table->string('amount_as_typed', 60)->nullable()->after('monthly_amount');
            $table->string('import_ref', 100)->nullable()->unique()->after('mode_of_payment');
        });
    }

    public function down(): void
    {
        Schema::table('benmp_registrations', function (Blueprint $table) {
            $table->dropUnique(['import_ref']);
            $table->dropColumn(['amount_as_typed', 'import_ref']);
        });
    }
};
