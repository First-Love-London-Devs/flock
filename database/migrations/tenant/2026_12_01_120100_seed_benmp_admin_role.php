<?php

use App\Models\RoleDefinition;
use Illuminate\Database\Migrations\Migration;

/**
 * The BENMP Admin role: read-only sight of the BENMP partner registrations
 * in the app, and nothing else. Not held at a group, like the Understanding
 * Campaign role.
 */
return new class extends Migration
{
    public function up(): void
    {
        RoleDefinition::withTrashed()->firstOrCreate(
            ['slug' => 'benmp-admin'],
            [
                'name' => 'BENMP Admin',
                'description' => 'Sees the BENMP partner registrations (read only).',
                'permission_level' => 40,
                'applies_to_group_type_id' => null,
                'is_active' => true,
            ],
        );
    }

    public function down(): void
    {
        RoleDefinition::withTrashed()->where('slug', 'benmp-admin')->forceDelete();
    }
};
