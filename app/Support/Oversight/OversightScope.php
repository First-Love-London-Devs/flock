<?php

namespace App\Support\Oversight;

use App\Models\Group;
use App\Models\Leader;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which groups, leaders and members the signed-in login may fix from the
 * Oversight pages.
 *
 * The Oversight role (and the group-wide admin) reach the whole tenant:
 * ids() is null and every check passes. An Overseer (a bishop) reaches only
 * their scope group and everything under it:
 *   - a group is in reach when its id is in that list;
 *   - a leader when they hold an active role on, or lead, a group in it, or
 *     their member record belongs to one (so someone new to a church who
 *     has no role yet can still be picked as its leader);
 *   - a member when they belong to a group in it.
 */
class OversightScope
{
    /** @return list<int>|null group ids in reach, or null for the whole tenant */
    public static function ids(): ?array
    {
        $ids = User::currentOversightScopeIds();

        return $ids === null ? null : array_values(array_unique(array_map('intval', $ids->all())));
    }

    public static function hasGroup(Group|int $group): bool
    {
        $ids = self::ids();
        $id = $group instanceof Group ? $group->id : $group;

        return $ids === null || in_array((int) $id, $ids, true);
    }

    public static function hasLeader(Leader $leader): bool
    {
        $ids = self::ids();

        return $ids === null || self::leaders(Leader::query(), $ids)->whereKey($leader->id)->exists();
    }

    public static function hasMember(Member $member): bool
    {
        $ids = self::ids();

        return $ids === null || $member->groups()->whereIn('groups.id', $ids)->exists();
    }

    /** Narrows a Leader query to the leaders in reach (no change for the whole tenant). */
    public static function constrainLeaders(Builder $query): Builder
    {
        $ids = self::ids();

        return $ids === null ? $query : self::leaders($query, $ids);
    }

    private static function leaders(Builder $query, array $ids): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereHas('leaderRoles', fn (Builder $r) => $r->where('is_active', true)->whereIn('group_id', $ids))
            ->orWhereIn('leaders.id', Group::query()->whereIn('id', $ids)->whereNotNull('leader_id')->select('leader_id'))
            ->orWhereHas('member.groups', fn (Builder $g) => $g->whereIn('groups.id', $ids)));
    }
}
