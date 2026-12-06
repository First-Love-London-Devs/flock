<?php

namespace App\Providers;

use App\Models\LeaderRole;
use App\Models\User;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        //
    ];

    /**
     * What the Oversight and Overseer roles may do to records through the
     * admin panel: hand out,
     * change and take back roles on the Roles page. Never restore, force
     * delete, replicate or bulk delete them.
     */
    public const OVERSEER_ROLE_ABILITIES = ['viewAny', 'view', 'create', 'update', 'delete'];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        /*
         * Gate 'oversee': who may use the Oversight pages and OversightActions.
         * The Oversight role (zone-wide), an Overseer (bishop, confined to
         * their own churches by User::oversightScopeIds()), or the group-wide
         * admin (an unconfined login), who can already see and change
         * everything. A country admin is not let in.
         */
        Gate::define('oversee', fn ($user) => $user instanceof User
            && ($user->hasOversightAccess() || $user->scope_group_id === null));

        /*
         * Both oversight roles are denied every record ability except on
         * leader roles.
         *
         * Filament runs these before-callbacks even for models that have no
         * policy (see filament/helpers.php authorize()), so this one rule
         * hides and refuses every resource in the panel, including ones added
         * later, without a policy per model. Custom pages are not model bound
         * and use HiddenFromOversight in their own canAccess().
         */
        Gate::before(function ($user, string $ability, array $arguments) {
            if (! $user instanceof User || ! $user->hasOversightAccess() || $ability === 'oversee') {
                return null;
            }

            $subject = $arguments[0] ?? null;
            $isRole = $subject instanceof LeaderRole || $subject === LeaderRole::class;

            return $isRole && in_array($ability, self::OVERSEER_ROLE_ABILITIES, true) ? null : false;
        });
    }
}
