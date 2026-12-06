<?php

namespace App\Console\Commands;

use App\Models\Group;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Make an existing admin panel login an Overseer (a bishop), or stop it
 * being one. An Overseer gets the Oversight pages, the same five fixes and
 * People > Roles, but only for the churches under their group: a country,
 * a network, or a single church.
 *
 * Runs inside one tenant, so call it through tenants:run:
 *
 *   php artisan tenants:run flock:overseer --tenants=<id> --argument="email=someone@example.com" --option="group=<group id>"
 *   php artisan tenants:run flock:overseer --tenants=<id> --argument="email=someone@example.com" --option="off=1"
 *
 * --group is required to turn it on and sets the login's scope_group_id.
 * The zone-wide role (every church) is flock:oversight.
 *
 * --off keeps scope_group_id, so the login is never widened beyond that
 * group; it then works as an ordinary admin for that group.
 */
class SetOverseer extends Command
{
    protected $signature = 'flock:overseer
        {email : Email of an existing admin login in this tenant}
        {--group= : Id of the group (country, network or church) whose churches they oversee}
        {--off : Stop them being an Overseer}';

    protected $description = 'Make an existing tenant admin login an Overseer (bishop) over one group\'s churches (or stop it being one)';

    public function handle(): int
    {
        // The central users table has no oversight_role column: that means
        // this was run outside a tenant.
        if (! Schema::hasColumn('users', 'oversight_role')) {
            $this->error('Run this inside a tenant: php artisan tenants:run flock:overseer --tenants=<id> --argument="email=..." --option="group=<id>"');

            return self::FAILURE;
        }

        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error("No admin login with the email {$this->argument('email')} in this tenant.");

            return self::FAILURE;
        }

        if ($this->option('off')) {
            if (! $user->isOverseer()) {
                $this->error($user->isOversight()
                    ? "{$user->email} has Oversight, not Overseer. Use flock:oversight with --off."
                    : "{$user->email} is not an Overseer, so there is nothing to turn off.");

                return self::FAILURE;
            }

            $user->forceFill(['oversight_role' => null])->save();
            $this->log($user, null, 'Overseer turned off');
            $group = $user->scopeGroup?->name ?? "group {$user->scope_group_id}";
            $this->info("{$user->email} is no longer an Overseer. They stay confined to {$group} as an ordinary admin there; remove the login if they should have no access.");

            return self::SUCCESS;
        }

        $groupId = $this->option('group');
        if (blank($groupId)) {
            $this->error('An Overseer needs --group=<group id>: the country, network or church whose churches they look after.');
            $this->line('For the zone-wide role over every church, use flock:oversight instead.');

            return self::FAILURE;
        }

        $group = ctype_digit((string) $groupId) ? Group::find((int) $groupId) : null;
        if (! $group) {
            $this->error("There is no group with the id {$groupId} in this tenant.");

            return self::FAILURE;
        }

        $was = $user->oversight_role;
        $user->forceFill(['oversight_role' => User::OVERSEER, 'scope_group_id' => $group->id])->save();
        $this->log($user, User::OVERSEER, "Overseer turned on for {$group->name}", ['scope_group_id' => $group->id, 'previous_role' => $was]);

        $this->info("{$user->email} is now an Overseer for {$group->name}: they see its churches on the Oversight pages and People > Roles, nothing else."
            .($was === User::OVERSIGHT ? ' This replaces their zone-wide Oversight.' : ''));

        return self::SUCCESS;
    }

    private function log(User $user, ?string $role, string $description, array $extra = []): void
    {
        activity('oversight')
            ->performedOn($user)
            ->withProperties(['oversight_role' => $role, ...$extra])
            ->log($description);
    }
}
