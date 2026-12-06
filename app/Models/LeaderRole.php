<?php

namespace App\Models;

use App\Models\Concerns\Trashable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class LeaderRole extends Model
{
    use HasFactory, LogsActivity, Trashable;

    protected $fillable = [
        'leader_id', 'role_definition_id', 'group_id',
        'assigned_at', 'expires_at', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'assigned_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * Who gave, changed or took back a role, and when. Roles hand out access,
     * and the Oversight and Overseer roles change them, so every change is on record.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['leader_id', 'role_definition_id', 'group_id', 'is_active'])
            ->logOnlyDirty();
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(Leader::class);
    }

    public function roleDefinition(): BelongsTo
    {
        return $this->belongsTo(RoleDefinition::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** The group even if it has since been deleted, so it can still be named. */
    public function groupWithDeleted(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id')->withTrashed();
    }

    /**
     * Roles that lead nothing: their group was deleted, or they never had one
     * and need one. Must agree with problem() below.
     */
    public function scopeNeedsFixing(Builder $query): void
    {
        $query->whereDoesntHave('group')->where(fn (Builder $q) => $q
            ->whereNotNull('leader_roles.group_id')
            ->orWhereDoesntHave('roleDefinition', fn (Builder $d) => $d->churchWide()));
    }

    /** What is wrong with this role, in words for the admin, or null. */
    public function problem(): ?string
    {
        if ($this->group_id === null) {
            return $this->roleDefinition?->isChurchWide() ? null : 'No group set';
        }

        $group = $this->groupWithDeleted;

        return ! $group || $group->trashed() ? 'Group deleted' : null;
    }

    public function restoreProblem(): ?string
    {
        return match (true) {
            ! $this->leader()->exists() => 'Restore the leader first.',
            ! $this->roleDefinition()->exists() => 'Restore the role type first.',
            static::where($this->only('leader_id', 'role_definition_id', 'group_id'))->exists() => 'They already have this role for that group.',
            default => null,
        };
    }
}
