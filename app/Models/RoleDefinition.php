<?php

namespace App\Models;

use App\Models\Concerns\Trashable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RoleDefinition extends Model
{
    use HasFactory, Trashable;

    protected $fillable = [
        'name', 'slug', 'description', 'permission_level',
        'applies_to_group_type_id', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'permission_level' => 'integer',
    ];

    /** The level LeaderScopeService::isSuperAdmin() reads as "everything". */
    public const TOP_LEVEL = 100;

    /** Roles that are never held at a group: they see the same thing everywhere. */
    public const GROUPLESS_SLUGS = ['benmp-admin'];

    public function groupType(): BelongsTo
    {
        return $this->belongsTo(GroupType::class, 'applies_to_group_type_id');
    }

    public function leaderRoles(): HasMany
    {
        return $this->hasMany(LeaderRole::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Roles that can reach past one country, so a country admin may not hand them out. */
    public function scopeChurchWide(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('permission_level', '>=', self::TOP_LEVEL)
            ->orWhereIn('slug', self::GROUPLESS_SLUGS));
    }

    public function isChurchWide(): bool
    {
        return $this->permission_level >= self::TOP_LEVEL || $this->isGroupless();
    }

    public function isGroupless(): bool
    {
        return in_array($this->slug, self::GROUPLESS_SLUGS, true);
    }

    public const IN_USE = "Leaders or reminders still use this role, so it can't be deleted.";

    protected static function booted(): void
    {
        static::deleting(fn (self $type) => $type->inUse() ? false : null);
    }

    public function inUse(): bool
    {
        return $this->leaderRoles()->exists() || AttendanceSchedule::where('role_definition_id', $this->id)->exists();
    }

    public function restoreProblem(): ?string
    {
        return static::where('slug', $this->slug)->exists() ? 'Another one now uses the same slug. Change that first.' : null;
    }
}
