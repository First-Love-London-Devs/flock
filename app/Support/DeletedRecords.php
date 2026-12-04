<?php

namespace App\Support;

use App\Models\AttendanceCounter;
use App\Models\AttendanceSchedule;
use App\Models\AttendanceSummary;
use App\Models\CampRegistration;
use App\Models\Group;
use App\Models\GroupType;
use App\Models\Leader;
use App\Models\LeaderRole;
use App\Models\Member;
use App\Models\NonMember;
use App\Models\RoleDefinition;
use App\Models\Setting;
use App\Models\UnderstandingCampaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What the admin's Deleted page shows: each kind of record, and which deleted
 * ones the signed-in admin may see and restore.
 *
 * Narrower than the live lists on purpose. A country admin sees a deleted
 * record only when it clearly sits in their country, and never a person who
 * has held church-wide access, since restoring them would hand it back.
 */
class DeletedRecords
{
    public const TYPES = [
        'members' => ['Members', Member::class],
        'leaders' => ['Leaders', Leader::class],
        'roles' => ['Roles', LeaderRole::class],
        'groups' => ['Groups', Group::class],
        'attendance' => ['Attendance', AttendanceSummary::class],
        'counts' => ['Attendance counts', AttendanceCounter::class],
        'reminders' => ['Attendance reminders', AttendanceSchedule::class],
        'non-members' => ['Non-members', NonMember::class],
        'welcome-forms' => ['Welcome forms', UnderstandingCampaign::class],
        'camp' => ['Camp registrations', CampRegistration::class],
        'group-types' => ['Group types', GroupType::class],
        'role-types' => ['Role types', RoleDefinition::class],
        'settings' => ['Settings', Setting::class],
    ];

    /** Deleted records of one kind that this admin may see, newest first. */
    public static function query(string $type): Builder
    {
        $query = self::TYPES[$type][1]::onlyTrashed()->latest('deleted_at')->with(match ($type) {
            'leaders' => ['member' => self::kept(...), 'leaderRoles' => self::kept(...), 'leaderRoles.group' => self::kept(...)],
            'roles' => ['leader' => self::kept(...), 'leader.member' => self::kept(...), 'roleDefinition' => self::kept(...), 'group' => self::kept(...)],
            'members' => ['groups' => self::kept(...)],
            'groups' => ['groupType' => self::kept(...), 'parent' => self::kept(...)],
            'attendance', 'counts', 'non-members' => ['group' => self::kept(...)],
            'reminders' => ['streamGroup' => self::kept(...)],
            'welcome-forms' => ['stream' => self::kept(...)],
            default => [],
        });

        $ids = self::scopeIds();

        return $ids === null ? $query : self::confine($query, $type, $ids);
    }

    private static function kept($query): void
    {
        $query->withTrashed();
    }

    private static function confine(Builder $query, string $type, Collection $ids): Builder
    {
        $inGroups = fn ($q) => $q->withTrashed()->whereIn('groups.id', $ids);
        $churchWide = fn ($q) => $q->withTrashed()
            ->whereHas('roleDefinition', fn ($d) => $d->withTrashed()->churchWide());

        return match ($type) {
            'members' => $query
                ->whereHas('groups', $inGroups)
                ->whereDoesntHave('leader', fn ($l) => $l->withTrashed()->whereHas('leaderRoles', $churchWide)),
            'leaders' => $query
                ->where(fn ($q) => $q
                    ->whereHas('leaderRoles', fn ($r) => $r->withTrashed()->whereIn('group_id', $ids))
                    ->orWhereHas('member', fn ($m) => $m->withTrashed()->whereHas('groups', $inGroups)))
                ->whereDoesntHave('leaderRoles', $churchWide),
            'roles' => $query
                ->whereIn('group_id', $ids)
                ->whereDoesntHave('roleDefinition', fn ($d) => $d->withTrashed()->churchWide()),
            'groups' => $query->whereIn('id', $ids),
            'attendance', 'counts', 'non-members' => $query->whereIn('group_id', $ids),
            'reminders' => $query->whereIn('stream_group_id', $ids),
            'welcome-forms' => $query->where(fn ($q) => $q->whereIn('stream_id', $ids)->orWhereIn('allocated_group_id', $ids)),
            // Shared by every country, so only the group-wide login sees them.
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * The admin's part of the tree, deleted groups and what sits under them
     * included. Null means the whole church. Only for this page: everywhere
     * else a deleted group must not widen what anyone sees.
     */
    private static function scopeIds(): ?Collection
    {
        $live = User::currentScopeIds();

        if ($live === null) {
            return null;
        }

        $ids = collect($live);
        $parents = $ids;

        while ($parents->isNotEmpty()) {
            $parents = Group::withTrashed()->whereIn('parent_id', $parents)->whereNotIn('id', $ids)->pluck('id');
            $ids = $ids->merge($parents);
        }

        return $ids;
    }

    public static function name(Model $record): string
    {
        return (string) match (true) {
            $record instanceof Leader => $record->member?->full_name ?? $record->username,
            $record instanceof LeaderRole => ($record->leader?->member?->full_name ?? $record->leader?->username ?? 'Unknown')
                .', '.($record->roleDefinition?->name ?? 'role'),
            $record instanceof AttendanceSummary => $record->date?->format('j M Y').', '.(int) $record->total_attendance.' people',
            $record instanceof AttendanceCounter => $record->date?->format('j M Y').', '.$record->total_count.' people',
            $record instanceof AttendanceSchedule => now()->startOfWeek(0)->addDays($record->day_of_week)->format('l').' '.substr((string) $record->start_time, 0, 5),
            $record instanceof UnderstandingCampaign => trim("{$record->first_name} {$record->last_name}"),
            $record instanceof Setting => $record->key,
            default => $record->full_name ?? $record->name,
        };
    }

    public static function group(Model $record): ?string
    {
        return match (true) {
            $record instanceof Member => $record->groups->pluck('name')->implode(', '),
            $record instanceof Leader => $record->leaderRoles->pluck('group.name')->filter()->unique()->implode(', '),
            $record instanceof Group => collect([$record->groupType?->name, $record->parent?->name])->filter()->implode(' in '),
            $record instanceof AttendanceSchedule => $record->streamGroup?->name,
            $record instanceof UnderstandingCampaign => $record->stream?->name,
            $record instanceof CampRegistration => $record->church_label,
            default => $record->relationLoaded('group') ? $record->group?->name : null,
        } ?: null;
    }

    public static function search(Builder $query, string $type, string $search): void
    {
        $person = function ($q) use ($search) {
            foreach (preg_split('/\s+/', trim($search)) as $word) {
                $q->where(fn ($w) => $w->where('first_name', 'like', "%{$word}%")->orWhere('last_name', 'like', "%{$word}%"));
            }
        };
        $member = fn ($q) => $q->withTrashed()->where($person);
        $named = fn ($q) => $q->withTrashed()->where('name', 'like', "%{$search}%");

        match ($type) {
            'members', 'non-members', 'welcome-forms' => $query->where($person),
            'leaders' => $query->where(fn ($q) => $q->where('username', 'like', "%{$search}%")->orWhereHas('member', $member)),
            'roles' => $query->where(fn ($q) => $q
                ->whereHas('leader', fn ($l) => $l->withTrashed()->whereHas('member', $member))
                ->orWhereHas('group', $named)),
            'attendance', 'counts' => $query->whereHas('group', $named),
            'reminders' => $query->whereHas('streamGroup', $named),
            'camp' => $query->where('full_name', 'like', "%{$search}%"),
            'settings' => $query->where('key', 'like', "%{$search}%"),
            default => $query->where('name', 'like', "%{$search}%"),
        };
    }
}
