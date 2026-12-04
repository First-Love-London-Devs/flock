<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deleted records are kept, so they can be seen and restored.
 *
 * A kept record must not stop the same thing being added again, so each unique
 * index now counts only live rows: the last part of the index is 1 for a live
 * row and null for a deleted one, and nulls never clash.
 *
 * The new index is made before the old one goes, because MySQL will not drop
 * an index that a foreign key leans on.
 */
return new class extends Migration
{
    private const TABLES = [
        'leaders', 'leader_roles', 'attendance_summaries', 'non_members', 'group_types',
        'role_definitions', 'attendance_counters', 'attendance_schedules',
        'understanding_campaigns', 'camp_registrations', 'settings',
    ];

    private const UNIQUES = [
        ['members', ['email']],
        ['leaders', ['member_id']],
        ['leaders', ['user_id']],
        ['leaders', ['username']],
        ['leader_roles', ['leader_id', 'role_definition_id', 'group_id']],
        ['attendance_summaries', ['group_id', 'date']],
        ['attendance_counters', ['group_id', 'date']],
        ['group_types', ['slug']],
        ['role_definitions', ['slug']],
        ['settings', ['key']],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->softDeletes());
        }

        $q = DB::getDriverName() === 'sqlite' ? '"' : '`';

        foreach (self::UNIQUES as [$table, $columns]) {
            $name = $table.'_'.implode('_', $columns);
            $list = implode(', ', array_map(fn ($c) => $q.$c.$q, $columns));

            DB::statement("create unique index {$name}_live on {$q}{$table}{$q} ({$list}, (case when deleted_at is null then 1 end))");
            Schema::table($table, fn (Blueprint $t) => $t->dropUnique("{$name}_unique"));
        }
    }

    public function down(): void
    {
        foreach (self::UNIQUES as [$table, $columns]) {
            $name = $table.'_'.implode('_', $columns);

            Schema::table($table, fn (Blueprint $t) => $t->unique($columns));
            Schema::table($table, fn (Blueprint $t) => $t->dropIndex("{$name}_live"));
        }

        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropSoftDeletes());
        }
    }
};
