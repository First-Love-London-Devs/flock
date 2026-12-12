<?php

namespace App\Services;

use App\Models\AttendanceSummary;
use App\Models\Group;
use App\Models\Leader;
use App\Services\DomainScope;
use Illuminate\Support\Collection;

class LeaderScopeService
{
    protected ?Collection $accessibleGroupIds = null;
    protected ?Leader $leader = null;
    protected ?bool $cachedIsSuperAdmin = null;

    public function setLeader(Leader $leader): static
    {
        $this->leader = $leader;
        $this->accessibleGroupIds = null;
        $this->cachedIsSuperAdmin = null;

        return $this;
    }

    public function getLeader(): ?Leader
    {
        return $this->leader;
    }

    public function isSuperAdmin(): bool
    {
        if ($this->cachedIsSuperAdmin !== null) {
            return $this->cachedIsSuperAdmin;
        }

        if (!$this->leader) {
            return $this->cachedIsSuperAdmin = false;
        }

        /*
         * Tenant-wide means a top-level role attached to NO group.
         *
         * The group used to be ignored entirely, so a bishop over one country
         * still reached all forty churches and there was no way to say
         * otherwise: pointing the role at Belgium changed nothing. Reading the
         * group makes the distinction expressible. No group still means the
         * whole tenant, so every existing account behaves exactly as before;
         * a group means everything beneath it, via the ordinary path below.
         */
        return $this->cachedIsSuperAdmin = $this->leader->leaderRoles()
            ->where('is_active', true)
            ->whereNull('group_id')
            ->whereHas('roleDefinition', fn ($q) => $q->where('permission_level', 100))
            ->exists();
    }

    public function getAccessibleGroupIds(): Collection
    {
        if ($this->accessibleGroupIds !== null) {
            return $this->accessibleGroupIds;
        }

        if (!$this->leader) {
            $this->accessibleGroupIds = collect();
            return $this->accessibleGroupIds;
        }

        if ($this->isSuperAdmin()) {
            $this->accessibleGroupIds = $this->confine(Group::pluck('id'));
            return $this->accessibleGroupIds;
        }

        $assignedGroupIds = $this->leader->leaderRoles()
            ->where('is_active', true)
            ->whereNotNull('group_id')
            ->pluck('group_id');

        $allIds = collect();
        foreach ($assignedGroupIds as $groupId) {
            $group = Group::find($groupId);
            if ($group) {
                $allIds = $allIds->merge($group->allGroupIds());
            }
        }

        if ($this->leader->ledGroup) {
            $allIds = $allIds->merge($this->leader->ledGroup->allGroupIds());
        }

        $this->accessibleGroupIds = $this->confine($allIds->unique()->values());

        return $this->accessibleGroupIds;
    }

    /** Narrow to the country the request arrived through. @see DomainScope::confine */
    protected function confine(Collection $ids): Collection
    {
        return DomainScope::confine($ids);
    }

    public function canAccessGroup(int $groupId): bool
    {
        // Super admins are checked against the same narrowed set as anyone
        // else. Returning true unconditionally here would have let a group
        // admin act on Sweden while ostensibly inside Belgium, which is the
        // opposite of what a lens is for.
        return $this->getAccessibleGroupIds()->contains($groupId);
    }

    /**
     * Whether the signed-in leader may change or delete a register already sent.
     *
     * Anyone over a group may send its register when none has been sent: that
     * covers the leader who forgets and the Bacenta whose leader has no login,
     * which governors in Belgium have been doing every week. What they may not
     * do is overwrite or delete a register the group's own leader sent while
     * that leader can still sign in. The leader can always correct their own,
     * and can correct one somebody else sent for them. Admins correct through
     * the web admin, which this does not touch.
     */
    public function canChangeRegister(AttendanceSummary $summary): bool
    {
        if (!$this->leader || !$this->canAccessGroup($summary->group_id)) {
            return false;
        }

        $group = Group::withTrashed()->find($summary->group_id);
        $ownLeaderId = $group?->leader_id;

        if ($ownLeaderId === null || $ownLeaderId === $this->leader->id) {
            return true;
        }

        $sentByOwnLeader = (int) $summary->submitted_by_leader_id === (int) $ownLeaderId;

        return !$sentByOwnLeader || !self::canSignIn(Leader::withTrashed()->find($ownLeaderId));
    }

    /** A leader who can open the app: active, not deleted, with a username and password. */
    public static function canSignIn(?Leader $leader): bool
    {
        return $leader !== null
            && !$leader->trashed()
            && $leader->is_active
            && filled($leader->username)
            && filled($leader->getAttributes()['password'] ?? null);
    }

    /* Both scopes below used to return the query untouched for a super
       admin. That is correct while a leader's reach is the only thing
       narrowing it, and wrong once a domain can narrow too: a group admin
       inside belgium. would have been handed every group and every member
       in all eight countries, while every other screen showed them
       Belgium. They now go through getAccessibleGroupIds() like anyone
       else, which is a no-op when no domain scope applies. */
    public function scopeGroupsQuery($query)
    {
        if ($this->isSuperAdmin() && DomainScope::groupIds() === null) {
            return $query;
        }

        return $query->whereIn('id', $this->getAccessibleGroupIds());
    }

    public function scopeMembersQuery($query)
    {
        if ($this->isSuperAdmin() && DomainScope::groupIds() === null) {
            return $query;
        }

        return $query->whereHas('groups', fn ($q) => $q->whereIn('groups.id', $this->getAccessibleGroupIds()));
    }
}
