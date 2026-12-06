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

    /**
     * The group-type ids that ARE Bacentas on this tenant: types that track
     * attendance, minus the Sonta/ministry ones. Not a fixed slug, because
     * tenants name the type differently ("cell-group", "bacenta"). Shared by
     * the app's admin section and the Oversight report.
     *
     * @return array<int, int>
     */
    public static function bacentaTypeIds(): array
    {
        return static::where('tracks_attendance', true)->get(['id', 'slug'])
            ->reject(fn ($t) => preg_match('/sonta|ministry/i', (string) $t->slug))
            ->pluck('id')->map(fn ($v) => (int) $v)->values()->all();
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
