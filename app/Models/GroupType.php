<?php

namespace App\Models;

use App\Models\Concerns\Trashable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GroupType extends Model
{
    use HasFactory, Trashable;

    protected $fillable = [
        'name', 'slug', 'description', 'level', 'color', 'icon',
        'tracks_attendance', 'is_active',
    ];

    protected $casts = [
        'tracks_attendance' => 'boolean',
        'is_active' => 'boolean',
        'level' => 'integer',
    ];

    public function groups(): HasMany
    {
        return $this->hasMany(Group::class);
    }

    public function roleDefinitions(): HasMany
    {
        return $this->hasMany(RoleDefinition::class, 'applies_to_group_type_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public const IN_USE = "Groups or roles still use this type, so it can't be deleted.";

    protected static function booted(): void
    {
        static::deleting(fn (self $type) => $type->inUse() ? false : null);
    }

    public function inUse(): bool
    {
        return $this->groups()->exists() || $this->roleDefinitions()->exists();
    }

    public function restoreProblem(): ?string
    {
        return static::where('slug', $this->slug)->exists() ? 'Another one now uses the same slug. Change that first.' : null;
    }
}
