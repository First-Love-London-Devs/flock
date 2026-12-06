<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Turn the Overseer on or off for an existing admin panel login.
 *
 * Runs inside one tenant, so call it through tenants:run:
 *
 *   php artisan tenants:run flock:overseer --tenants=<id> --argument="email=someone@example.com"
 *   php artisan tenants:run flock:overseer --tenants=<id> --argument="email=someone@example.com" --option="off=1"
 *
 * There is deliberately no screen for this: the Overseer cannot make another
 * Overseer, and nobody else needs to. Creating the login itself stays with
 * tenant:create-user.
 */
class SetOverseer extends Command
{
    protected $signature = 'flock:overseer
        {email : Email of an existing admin login in this tenant}
        {--off : Turn the Overseer off again}';

    protected $description = 'Make an existing tenant admin login an Overseer (or stop it being one)';

    public function handle(): int
    {
        // The central users table has no is_overseer column: that means this
        // was run outside a tenant.
        if (! Schema::hasColumn('users', 'is_overseer')) {
            $this->error('Run this inside a tenant: php artisan tenants:run flock:overseer --tenants=<id> --argument="email=..."');

            return self::FAILURE;
        }

        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error("No admin login with the email {$this->argument('email')} in this tenant.");

            return self::FAILURE;
        }

        $on = ! $this->option('off');
        $user->forceFill(['is_overseer' => $on])->save();

        activity('oversight')
            ->performedOn($user)
            ->withProperties(['is_overseer' => $on])
            ->log($on ? 'Overseer turned on' : 'Overseer turned off');

        $this->info($on
            ? "{$user->email} is now an Overseer: they see the Oversight pages and People > Roles, nothing else."
            : "{$user->email} is no longer an Overseer.");

        return self::SUCCESS;
    }
}
