<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Turn the zone-wide Oversight role on or off for an existing admin panel
 * login: every church and network in the tenant, the five fixes and
 * People > Roles, nothing else.
 *
 * Runs inside one tenant, so call it through tenants:run:
 *
 *   php artisan tenants:run flock:oversight --tenants=<id> --argument="email=someone@example.com"
 *   php artisan tenants:run flock:oversight --tenants=<id> --argument="email=someone@example.com" --option="off=1"
 *
 * Oversight is zone-wide, so a login confined to a group (scope_group_id) is
 * refused rather than quietly widened. A bishop over some churches is an
 * Overseer instead: flock:overseer --group=<id>.
 *
 * There is deliberately no screen for this. Creating the login itself stays
 * with tenant:create-user or flock:admin-login-link --create.
 */
class SetOversight extends Command
{
    protected $signature = 'flock:oversight
        {email : Email of an existing admin login in this tenant}
        {--off : Turn Oversight off again}';

    protected $description = 'Give an existing tenant admin login the zone-wide Oversight role (or take it away)';

    public function handle(): int
    {
        // The central users table has no oversight_role column: that means
        // this was run outside a tenant.
        if (! Schema::hasColumn('users', 'oversight_role')) {
            $this->error('Run this inside a tenant: php artisan tenants:run flock:oversight --tenants=<id> --argument="email=..."');

            return self::FAILURE;
        }

        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error("No admin login with the email {$this->argument('email')} in this tenant.");

            return self::FAILURE;
        }

        if ($this->option('off')) {
            if (! $user->isOversight()) {
                $this->error($user->isOverseer()
                    ? "{$user->email} is an Overseer, not Oversight. Use flock:overseer with --off."
                    : "{$user->email} does not have Oversight, so there is nothing to turn off.");

                return self::FAILURE;
            }

            $user->forceFill(['oversight_role' => null])->save();
            $this->log($user, null, 'Oversight turned off');
            $this->info("{$user->email} no longer has Oversight. They are a full admin again; remove the login if they should have no access.");

            return self::SUCCESS;
        }

        if ($user->scope_group_id !== null) {
            $group = $user->scopeGroup?->name ?? "group {$user->scope_group_id}";
            $this->error("{$user->email} is confined to {$group}, and Oversight is zone-wide, so nothing was changed. "
                .'For a bishop over those churches use flock:overseer --group='.$user->scope_group_id.'.');

            return self::FAILURE;
        }

        $user->forceFill(['oversight_role' => User::OVERSIGHT])->save();
        $this->log($user, User::OVERSIGHT, 'Oversight turned on');
        $this->info("{$user->email} now has Oversight: they see every church on the Oversight pages and People > Roles, nothing else.");

        return self::SUCCESS;
    }

    private function log(User $user, ?string $role, string $description): void
    {
        activity('oversight')
            ->performedOn($user)
            ->withProperties(['oversight_role' => $role])
            ->log($description);
    }
}
