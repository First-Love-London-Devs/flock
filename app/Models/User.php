<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser
{
    use HasApiTokens, HasFactory, Notifiable;

    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() === 'central') {
            return $this->is_super_admin ?? false;
        }

        return true;
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_super_admin',
        'scope_group_id',
    ];

    /** The country (or any group) this admin is confined to, if any. */
    public function scopeGroup(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'scope_group_id');
    }

    /**
     * Group ids this admin may see, or null for the whole tenant.
     *
     * Null rather than "all ids" on purpose, so callers can tell the
     * difference between "unrestricted" and "restricted to nothing" and
     * skip the filter entirely in the first case.
     */
    public function scopedGroupIds(): ?Collection
    {
        if (! $this->scope_group_id) {
            // An Overseer is always confined. One with no group (which the
            // command never allows) sees nothing rather than everything.
            return $this->isOverseer() ? collect() : null;
        }

        $group = $this->scopeGroup;

        return $group ? $group->allGroupIds() : collect();
    }

    /**
     * The panel user for the current request, if one is signed in.
     *
     * Filament resources are static, so this is where they reach for the
     * scope rather than each one repeating the auth lookup.
     */
    public static function currentScopeIds(): ?Collection
    {
        $user = auth()->user();

        return $user instanceof self ? $user->scopedGroupIds() : null;
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_super_admin' => 'boolean',
        'scope_group_id' => 'integer',
    ];

    /** users.oversight_role: the zone-wide role (every church in the tenant). */
    public const OVERSIGHT = 'oversight';

    /** users.oversight_role: a bishop, confined to the churches under scope_group_id. */
    public const OVERSEER = 'overseer';

    /*
     * oversight_role is deliberately not fillable: it is only ever set by the
     * flock:oversight and flock:overseer commands, never by a form or a mass
     * update.
     */

    /** The zone-wide Oversight role: every church and network in the tenant. */
    public function isOversight(): bool
    {
        return $this->oversight_role === self::OVERSIGHT;
    }

    /** An Overseer (bishop): the Oversight pages and fixes for their own churches only. */
    public function isOverseer(): bool
    {
        return $this->oversight_role === self::OVERSEER;
    }

    /** Either role: sees the Oversight pages and People > Roles, nothing else. */
    public function hasOversightAccess(): bool
    {
        return $this->isOversight() || $this->isOverseer();
    }

    /** Whether the panel user for this request has the zone-wide Oversight role. */
    public static function currentIsOversight(): bool
    {
        $user = auth()->user();

        return $user instanceof self && $user->isOversight();
    }

    /** Whether the panel user for this request is an Overseer (bishop). */
    public static function currentIsOverseer(): bool
    {
        $user = auth()->user();

        return $user instanceof self && $user->isOverseer();
    }

    /** Whether the panel user for this request has either oversight role. */
    public static function currentHasOversightAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof self && $user->hasOversightAccess();
    }

    /**
     * The group ids the Oversight pages and fixes are confined to for this
     * login: null (the whole tenant) for the Oversight role and the
     * group-wide admin, the scope group and everything under it for an
     * Overseer.
     */
    public function oversightScopeIds(): ?Collection
    {
        return $this->isOversight() ? null : $this->scopedGroupIds();
    }

    /** oversightScopeIds() for the panel user of this request (null if nobody is signed in). */
    public static function currentOversightScopeIds(): ?Collection
    {
        $user = auth()->user();

        return $user instanceof self ? $user->oversightScopeIds() : null;
    }

    /**
     * The group-wide admin: unconfined and neither oversight role. Pages
     * that only the top admin may use (settings, role types, imports) check
     * this rather than "unscoped", because the Oversight role is unscoped too.
     */
    public static function currentIsFullAdmin(): bool
    {
        return static::currentScopeIds() === null && ! static::currentHasOversightAccess();
    }
}
