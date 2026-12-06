<?php

namespace App\Models;

use App\Models\Concerns\Trashable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Leader extends Authenticatable
{
    use HasApiTokens, HasFactory, LogsActivity, Trashable;

    protected $fillable = [
        'member_id', 'user_id', 'username', 'password', 'is_active', 'notification_token',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
        'login_link_sent_at' => 'datetime',
    ];

    protected $hidden = [
        'password',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['username', 'is_active']);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function leaderRoles(): HasMany
    {
        return $this->hasMany(LeaderRole::class);
    }

    public function ledGroup(): HasOne
    {
        return $this->hasOne(Group::class, 'leader_id');
    }

    public function hasRole(string $roleSlug): bool
    {
        return $this->leaderRoles()
            ->where('is_active', true)
            ->whereHas('roleDefinition', fn ($q) => $q->where('slug', $roleSlug))
            ->exists();
    }

    public function hasAnyRole(array $roleSlugs): bool
    {
        return $this->leaderRoles()
            ->where('is_active', true)
            ->whereHas('roleDefinition', fn ($q) => $q->whereIn('slug', $roleSlugs))
            ->exists();
    }

    public function setPasswordAttribute($value): void
    {
        $this->attributes['password'] = Hash::needsRehash($value) ? Hash::make($value) : $value;
    }

    /**
     * leader id => the newest moment any of their app tokens was used (or,
     * if never used, created). One query for all leaders, or just $ids.
     *
     * @return array<int, Carbon>
     */
    public static function newestTokenTimes(?array $ids = null): array
    {
        return DB::table('personal_access_tokens')
            ->where('tokenable_type', (new static)->getMorphClass())
            ->when($ids !== null, fn ($q) => $q->whereIn('tokenable_id', $ids))
            ->get(['tokenable_id', 'last_used_at', 'created_at'])
            ->groupBy('tokenable_id')
            ->map(fn ($rows) => $rows->map(fn ($t) => Carbon::parse($t->last_used_at ?? $t->created_at))->sortDesc()->first())
            ->mapWithKeys(fn ($time, $id) => [(int) $id => $time])
            ->all();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    protected static function booted(): void
    {
        // Sign them out of the app and stop its notifications. Restored
        // leaders log in again, which turns notifications back on.
        static::deleted(function (Leader $leader) {
            $leader->tokens()->delete();
            PushToken::where('leader_id', $leader->id)->update(['is_active' => false]);
        });
    }

    protected function deletedTogether(): array
    {
        return [$this->leaderRoles()];
    }

    public function restoreProblem(): ?string
    {
        return match (true) {
            ! $this->member()->exists() => 'Restore their member record first.',
            static::where('member_id', $this->member_id)->exists() => 'This person already has a newer leader login.',
            static::where('username', $this->username)->exists() => "Another leader now uses the username {$this->username}. Change theirs first.",
            default => null,
        };
    }
}
