<?php

namespace App\Console\Commands;

use App\Http\Controllers\Web\AdminPasswordController;
use App\Mail\AdminLoginLink as AdminLoginLinkMail;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Email a web admin (panel login) a one-time link to set their own password.
 * The panel has no forgot-password, and no password is ever written anywhere.
 *
 * Runs inside one tenant, so call it through tenants:run:
 *
 *   php artisan tenants:run flock:admin-login-link --tenants=<id> --argument="email=someone@example.com"
 *   php artisan tenants:run flock:admin-login-link --tenants=<id> --argument="email=someone@example.com" --option="create=1" --option="name=Their Name"
 *
 * With --create and no such login, it creates one (unconfined, a long random
 * password nobody sees) first. It never touches oversight_role: that stays
 * with flock:oversight and flock:overseer. It never prints the link, the password or any token.
 */
class AdminLoginLink extends Command
{
    protected $signature = 'flock:admin-login-link
        {email : Email of the admin login in this tenant}
        {--create : Create the admin login first if there is none}
        {--name= : Name for a login made with --create (defaults to the part of the email before the @)}';

    protected $description = 'Email a tenant web admin a one-time link to set their password (optionally creating the login)';

    public function handle(): int
    {
        // The central users table has no oversight_role column: that means this
        // was run outside a tenant.
        if (! Schema::hasColumn('users', 'oversight_role')) {
            $this->error('Run this inside a tenant: php artisan tenants:run flock:admin-login-link --tenants=<id> --argument="email=..."');

            return self::FAILURE;
        }

        $email = strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }

        $user = User::whereRaw('lower(email) = ?', [$email])->first();
        $created = false;

        if (! $user) {
            if (! $this->option('create')) {
                $this->error("No admin login with the email {$email} in this tenant. Add --create to make one.");

                return self::FAILURE;
            }

            $user = new User;
            $user->forceFill([
                'name' => $this->option('name') ?: Str::before($email, '@'),
                'email' => $email,
                'password' => Str::password(64), // nobody ever sees it; the link replaces it
                'email_verified_at' => now(),
                'scope_group_id' => null,
            ])->save();
            $created = true;

            activity('oversight')->performedOn($user)->log('Admin login created by flock:admin-login-link');
        }

        // tenants:run has no request, so the link would point at APP_URL.
        // Point it at this tenant's own domain instead.
        if ($domain = $this->tenantDomain()) {
            $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
            URL::forceRootUrl($scheme.'://'.$domain);
        }

        try {
            Mail::to($user->email)->send(new AdminLoginLinkMail(
                $user,
                AdminPasswordController::linkFor($user),
                (string) Setting::get('church_name', tenant('church_name') ?? 'Flock'),
            ));
        } finally {
            // tenants:run may go on to another tenant in this same process.
            URL::forceRootUrl(null);
        }

        activity('oversight')
            ->performedOn($user)
            ->withProperties(['email' => $user->email, 'created' => $created])
            ->log('Admin login link emailed');

        if ($created) {
            $this->info("Created admin login for {$user->email}");
        }
        $this->info("Login link emailed to {$user->email}");

        return self::SUCCESS;
    }

    private function tenantDomain(): ?string
    {
        $tenant = tenant();
        if (! $tenant || ! method_exists($tenant, 'domains')) {
            return null;
        }

        return $tenant->domains()->value('domain');
    }
}
