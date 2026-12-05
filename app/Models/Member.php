<?php

namespace App\Models;

use App\Models\Concerns\Trashable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Member extends Model
{
    use HasFactory, LogsActivity, Trashable;

    public const MEMBER_TYPES = [
        'member' => 'Member',
        'visitor' => 'Visitor',
        'first_timer' => 'First Timer',
        'new_convert' => 'New Convert',
    ];

    public const NBS_STATUSES = [
        'not_started' => 'Not Started',
        'in_progress' => 'In Progress',
        'completed' => 'Completed',
    ];

    /**
     * Status values shared by every spiritual growth-track course
     * (New Believers School, Strong Christian, and the Schools).
     */
    public const GROWTH_TRACK_STATUSES = self::NBS_STATUSES;

    /**
     * The growth-track course milestones that use a status column.
     */
    public const GROWTH_TRACK_COLUMNS = [
        'strong_christian_status',
        'school_of_the_word_status',
        'school_of_solid_foundation_status',
        'school_of_victorious_living_status',
        'school_of_apologetics_status',
        'school_of_evangelism_status',
    ];

    public const GENDERS = [
        'male' => 'Male',
        'female' => 'Female',
        'other' => 'Other',
    ];

    protected $fillable = [
        'first_name', 'last_name', 'email', 'phone_number', 'date_of_birth',
        'gender', 'address', 'street_name', 'postal_code', 'picture',
        'marital_status', 'occupation',
        'nbs_status', 'holy_ghost_baptism', 'water_baptism',
        'strong_christian_status', 'school_of_the_word_status',
        'school_of_solid_foundation_status', 'school_of_victorious_living_status',
        'school_of_apologetics_status', 'school_of_evangelism_status',
        'member_type', 'profile_completed',
        'member_since', 'is_active', 'notes', 'additional_info',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'member_since' => 'date',
        'is_active' => 'boolean',
        'holy_ghost_baptism' => 'boolean',
        'water_baptism' => 'boolean',
        'profile_completed' => 'boolean',
        'additional_info' => 'array',
    ];

    /**
     * Normalise an enum-ish value (gender, member_type, nbs_status) to its
     * canonical key — lower-cased with spaces as underscores. Lets imports
     * accept human spellings like "Female" or "First Timer".
     */
    public static function normalizeEnumValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $normalized = str_replace(' ', '_', mb_strtolower(trim($value)));

        return $normalized === '' ? null : $normalized;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['first_name', 'last_name', 'is_active']);
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_member')
            ->withPivot('joined_at', 'left_at', 'is_primary')
            ->withTimestamps();
    }

    public function leader(): HasOne
    {
        return $this->hasOne(Leader::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function getFullNameAttribute(): string
    {
        return $this->first_name.' '.$this->last_name;
    }

    public function getAvatarUrlAttribute(): string
    {
        if ($this->picture) {
            return $this->picture;
        }

        // Send only initials to the third-party placeholder service, never the full name.
        $initials = collect([$this->first_name, $this->last_name])
            ->filter()
            ->map(fn ($part) => mb_strtoupper(mb_substr(trim($part), 0, 1)))
            ->implode(' ');

        return 'https://ui-avatars.com/api/?name='.urlencode($initials ?: '?').'&background=random';
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Their login and roles go with them. */
    protected function deletedTogether(): array
    {
        return [$this->hasMany(Leader::class)];
    }

    public function restoreProblem(): ?string
    {
        $taken = $this->email ? static::where('email', $this->email)->first() : null;

        return $taken ? "{$taken->full_name} now has the same email. Change theirs first." : null;
    }
}
