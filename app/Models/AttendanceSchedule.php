<?php

namespace App\Models;

use App\Models\Concerns\Trashable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceSchedule extends Model
{
    use Trashable;

    protected $fillable = [
        'stream_group_id', 'role_definition_id', 'day_of_week',
        'start_time', 'end_time', 'is_active',
    ];

    protected $casts = [
        'day_of_week' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * What one schedule row must look like, wherever it is entered from.
     * Times are the church's local time, "HH:MM". $prefix nests them, e.g.
     * "schedule.*." to validate a list of rows.
     *
     * @return array<string, mixed>
     */
    public static function rules(string $prefix = ''): array
    {
        return [
            $prefix.'day_of_week' => ['required', 'integer', 'between:0,6'],
            $prefix.'start_time' => ['required', 'date_format:H:i'],
            $prefix.'end_time' => ['required', 'date_format:H:i', 'after:'.$prefix.'start_time'],
            $prefix.'role_definition_id' => ['required', 'integer', 'exists:role_definitions,id,deleted_at,NULL,is_active,1'],
        ];
    }

    public function streamGroup(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'stream_group_id');
    }

    public function roleDefinition(): BelongsTo
    {
        return $this->belongsTo(RoleDefinition::class, 'role_definition_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function restoreProblem(): ?string
    {
        return $this->roleDefinition()->exists() ? null : 'Restore the role type it notifies first.';
    }
}
