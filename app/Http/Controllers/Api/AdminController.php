<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSummary;
use App\Models\Group;
use App\Models\GroupType;
use App\Models\Leader;
use App\Models\LeaderRole;
use App\Models\Member;
use App\Models\RoleDefinition;
use App\Services\DomainScope;
use App\Services\LeaderScopeService;
use App\Services\MemberPhotoService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function __construct(protected LeaderScopeService $scope) {}

    // ─── Scope helpers ──────────────────────────────────────────────────────

    protected function adminGroupId(Request $request): int
    {
        $role = $request->user()->leaderRoles()
            ->where('is_active', true)
            ->whereNotNull('group_id')
            ->whereHas('roleDefinition', fn ($q) => $q->where('slug', 'admin'))
            ->first();

        abort_if(! $role, response()->json(['success' => false, 'message' => 'Admin group not assigned'], 403));

        return $role->group_id;
    }

    /**
     * Every group this admin may act on: their admin group and everything
     * under it, narrowed to the country the request came in through.
     *
     * These endpoints queried the whole tenant between June and now. That
     * was introduced to fix a real complaint — an admin sitting on a
     * gathering service could not see the wider church — but removing the
     * scope was the wrong lever for it; the right one is to attach the
     * admin role higher up. It only looked harmless because the tenant was
     * a single church, so "the tenant" and "their church" were the same
     * set. They stop being the same set the moment a tenant holds more
     * than one church, and then tenant-wide means every church's admin
     * reads and edits every other church's members.
     */
    protected function scopedGroupIds(Request $request): Collection
    {
        // A super admin acts on the whole tenant (domain-confined), so they
        // reach these endpoints without an admin-role-with-group of their own.
        if ($this->scope->isSuperAdmin()) {
            return $this->scope->getAccessibleGroupIds();
        }

        $root = Group::find($this->adminGroupId($request));

        return DomainScope::confine($root ? $root->allGroupIds() : collect());
    }

    /**
     * The group-type ids that ARE Bacentas on this tenant.
     *
     * Flock identifies a Bacenta by its group type *tracking attendance* — see
     * AssignUnderstandingCampaignRequest ("it must be a bacenta (tracks_attendance)"),
     * MemberResource, NewConverts, etc. — NOT by a fixed slug. The default seeder
     * names that type "cell-group", but a tenant may name it "bacenta" (gochurch
     * does). Sonta/ministry types also track attendance, so they are excluded here
     * by name. This is why the admin section (which used to hardcode "cell-group")
     * found zero Bacentas on tenants with custom type names.
     *
     * @return array<int, int>
     */
    protected function bacentaTypeIds(): array
    {
        return GroupType::where('tracks_attendance', true)->get()
            ->reject(fn ($t) => preg_match('/sonta|ministry/i', (string) $t->slug))
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /** The Sonta/ministry group-type ids (the attendance-tracking ones that aren't Bacentas). */
    protected function sontaTypeIds(): array
    {
        return GroupType::where('tracks_attendance', true)->get()
            ->filter(fn ($t) => preg_match('/sonta|ministry/i', (string) $t->slug))
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    protected function scopedBacenta(Request $request, int $id): Group
    {
        abort_if(
            ! $this->scopedGroupIds($request)->contains($id),
            response()->json(['success' => false, 'message' => 'Bacenta not in scope'], 403),
        );

        return Group::whereIn('group_type_id', $this->bacentaTypeIds())->findOrFail($id);
    }

    protected function scopedMember(Request $request, int $id): Member
    {
        $member = Member::with('groups')->findOrFail($id);

        // A member belongs to several groups, so one overlap is enough.
        // A member in no group at all belongs to everyone: see listMembers.
        $inScope = $member->groups->isEmpty()
            || $member->groups->pluck('id')
                ->intersect($this->scopedGroupIds($request))
                ->isNotEmpty();

        abort_if(! $inScope, response()->json(['success' => false, 'message' => 'Member not in scope'], 403));

        return $member;
    }

    // ─── Members ────────────────────────────────────────────────────────────

    public function listMembers(Request $request): JsonResponse
    {
        $search = $request->query('search');
        $perPage = (int) $request->query('per_page', 25);

        /* Members in no group at all stay visible to every admin. createMember
           deliberately allows a member with no bacenta, so scoping purely on
           group membership would let you create someone and then lose them:
           invisible in the list, and unassignable precisely because you can
           no longer see them. There are 22 such records on production today.
           They belong to no country either, so a country subdomain shows them
           too - being seen twice is recoverable, being seen by nobody is not. */
        $scopedIds = $this->scopedGroupIds($request);
        $query = Member::with(['groups:id,name'])
            ->where(fn ($q) => $q
                ->whereHas('groups', fn ($g) => $g->whereIn('groups.id', $scopedIds))
                ->orWhereDoesntHave('groups')
            );

        if ($search) {
            $query->where(fn ($q) => $q
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('phone_number', 'like', "%{$search}%")
            );
        }

        // "Missing data" filter: show only members whose chosen field is blank,
        // so an admin can find and fill the gaps. Whitelisted so a caller can't
        // filter on arbitrary columns.
        $missing = $request->query('missing');
        $missingFields = ['postal_code', 'phone_number', 'email', 'date_of_birth', 'gender', 'address'];
        if ($missing && in_array($missing, $missingFields, true)) {
            $query->where(fn ($q) => $q->whereNull($missing)->orWhere($missing, ''));
        }

        return $this->ok($query->paginate($perPage));
    }

    public function showMember(Request $request, int $id): JsonResponse
    {
        $bacentaTypeIds = $this->bacentaTypeIds();
        $member = $this->scopedMember($request, $id)->load('groups:id,name,group_type_id');

        $data = $member->toArray();
        $data['groups'] = $member->groups->map(fn ($g) => [
            'id' => $g->id,
            'name' => $g->name,
            'is_bacenta' => in_array((int) $g->group_type_id, $bacentaTypeIds, true),
        ])->values()->all();

        return $this->ok($data);
    }

    public function createMember(Request $request): JsonResponse
    {
        $data = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'phone_number' => 'nullable|string|max:30',
            'gender' => 'nullable|string|in:male,female',
            'date_of_birth' => 'nullable|date',
            'member_type' => 'nullable|string|max:50',
            'bacenta_id' => 'nullable|integer',
        ]);

        if (! empty($data['bacenta_id'])) {
            $this->scopedBacenta($request, $data['bacenta_id']);
        }

        $member = Member::create([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'phone_number' => $data['phone_number'] ?? null,
            'gender' => $data['gender'] ?? null,
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'member_type' => $data['member_type'] ?? null,
            'is_active' => true,
            'member_since' => now(),
        ]);

        if (! empty($data['bacenta_id'])) {
            $member->groups()->attach($data['bacenta_id'], [
                'joined_at' => now(),
                'is_primary' => true,
            ]);
        }

        return $this->ok($member->load('groups:id,name'));
    }

    public function updateMember(Request $request, int $id): JsonResponse
    {
        $member = $this->scopedMember($request, $id);

        $data = $request->validate([
            'first_name' => 'sometimes|string|max:100',
            'last_name' => 'sometimes|string|max:100',
            'phone_number' => 'sometimes|nullable|string|max:30',
            'email' => 'sometimes|nullable|email|max:255',
            'gender' => 'sometimes|nullable|string|in:male,female',
            'date_of_birth' => 'sometimes|nullable|date',
            'member_type' => 'sometimes|nullable|string|max:50',
            'address' => 'sometimes|nullable|string|max:255',
            'street_name' => 'sometimes|nullable|string|max:255',
            'postal_code' => 'sometimes|nullable|string|max:30',
            'is_active' => 'sometimes|boolean',
        ]);

        $member->update($data);

        return $this->ok($member->fresh()->load('groups:id,name'));
    }

    /** Admins can also photograph a member who is in no group yet, as a new one may be. */
    public function storeMemberPhoto(Request $request, MemberPhotoService $photos, int $id): JsonResponse
    {
        $member = $this->scopedMember($request, $id);
        $request->validate(MemberPhotoService::RULES);

        return $this->ok($photos->store($member, $request->file('photo')));
    }

    public function deactivateMember(Request $request, int $id): JsonResponse
    {
        $this->scopedMember($request, $id)->update(['is_active' => false]);

        return $this->ok(['message' => 'Member deactivated']);
    }

    public function updateMemberGroups(Request $request, int $id): JsonResponse
    {
        $member = $this->scopedMember($request, $id);

        $data = $request->validate([
            'bacenta_id' => 'nullable|integer|exists:groups,id,deleted_at,NULL',
            'sonta_id' => 'nullable|integer|exists:groups,id,deleted_at,NULL',
        ]);

        $scopedIds = $this->scopedGroupIds($request);

        // Only touch a Bacenta/Sonta that is actually CHANGING. Re-saving a member
        // whose existing Sonta lives outside the admin's scope (Basontas hang off a
        // stream, not the governorship) must not fail — the scope guard applies only
        // to a NEW group the admin is moving someone into, not to unchanged ones.
        // A kind that isn't mentioned is left alone; sending null removes it.
        if (array_key_exists('bacenta_id', $data)) {
            $this->reassignMemberGroup($member, $this->bacentaTypeIds(), $data['bacenta_id'], $scopedIds, true);
        }
        if (array_key_exists('sonta_id', $data)) {
            $this->reassignMemberGroup($member, $this->sontaTypeIds(), $data['sonta_id'], $scopedIds, false);
        }

        return $this->ok($member->fresh()->load('groups:id,name'));
    }

    /**
     * Move a member's group of one kind (Bacenta or Sonta) to $newId, but only if
     * it differs from what they already have. An unchanged assignment is left
     * untouched — including one outside the admin's scope — so a plain profile
     * save never trips the scope guard. A genuine change requires the new group to
     * be in scope (exists:groups,id only proves it is real, not that it is the
     * admin's to move someone into).
     */
    private function reassignMemberGroup(Member $member, array $typeIds, ?int $newId, Collection $scopedIds, bool $primary): void
    {
        if (empty($typeIds)) {
            return;
        }

        $currentIds = $member->groups()->whereIn('group_type_id', $typeIds)
            ->pluck('groups.id')->map(fn ($v) => (int) $v)->all();
        $newId = $newId ? (int) $newId : null;

        $unchanged = ($newId === null && $currentIds === []) || ($newId !== null && $currentIds === [$newId]);
        if ($unchanged) {
            return;
        }

        if ($newId !== null) {
            abort_if(
                ! $scopedIds->contains($newId),
                response()->json(['success' => false, 'message' => 'Group not in scope'], 403),
            );
        }

        if ($currentIds) {
            $member->groups()->detach($currentIds);
        }
        if ($newId !== null) {
            $member->groups()->attach($newId, ['joined_at' => now(), 'is_primary' => $primary]);
        }
    }

    // ─── Bacentas ───────────────────────────────────────────────────────────

    public function listSontas(Request $request): JsonResponse
    {
        // scopedGroupIds is the whole tenant for a super admin and the admin's
        // own subtree otherwise, both domain-confined. Filtering by group type
        // below means including the scope root (a governorship, never a Bacenta
        // or Sonta) changes nothing for a regular admin.
        $subtreeIds = $this->scopedGroupIds($request);
        $search = $request->query('search');

        $query = Group::whereIn('id', $subtreeIds)
            ->whereIn('group_type_id', $this->sontaTypeIds())
            ->where('is_active', true)
            ->withCount('members');

        if ($search) {
            $query->where('name', 'like', "%{$search}%");
        }

        return $this->ok($query->get());
    }

    public function listBacentas(Request $request): JsonResponse
    {
        // scopedGroupIds is the whole tenant for a super admin and the admin's
        // own subtree otherwise, both domain-confined. Filtering by group type
        // below means including the scope root (a governorship, never a Bacenta
        // or Sonta) changes nothing for a regular admin.
        $subtreeIds = $this->scopedGroupIds($request);
        $search = $request->query('search');

        $query = Group::whereIn('id', $subtreeIds)
            ->whereIn('group_type_id', $this->bacentaTypeIds())
            ->where('is_active', true)
            ->withCount('members');

        if ($search) {
            $query->where('name', 'like', "%{$search}%");
        }

        return $this->ok($query->get());
    }

    public function showBacenta(Request $request, int $id): JsonResponse
    {
        return $this->ok($this->scopedBacenta($request, $id)->loadCount('members'));
    }

    public function createBacenta(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => 'required|string|max:150']);

        $parentId = $this->adminGroupId($request);
        $bacentaTypeId = $this->bacentaTypeIds()[0] ?? null;
        abort_if(! $bacentaTypeId, response()->json(['success' => false, 'message' => 'No Bacenta group type on this tenant'], 422));

        $bacenta = Group::create([
            'name' => $data['name'],
            'parent_id' => $parentId,
            'group_type_id' => $bacentaTypeId,
            'is_active' => true,
        ]);

        return $this->ok($bacenta->loadCount('members'));
    }

    public function updateBacenta(Request $request, int $id): JsonResponse
    {
        $bacenta = $this->scopedBacenta($request, $id);

        $data = $request->validate([
            'name' => 'sometimes|string|max:150',
            'is_active' => 'sometimes|boolean',
        ]);

        $bacenta->update($data);

        return $this->ok($bacenta->fresh()->loadCount('members'));
    }

    public function deactivateBacenta(Request $request, int $id): JsonResponse
    {
        $this->scopedBacenta($request, $id)->update(['is_active' => false]);

        return $this->ok(['message' => 'Bacenta deactivated']);
    }

    // ─── Leadership roles ─────────────────────────────────────────────────────

    /**
     * The only roles an admin may hand out. Appointing overseers is above this
     * role — an admin makes the on-the-ground leaders (a Bacenta's cell leader,
     * a ministry's leader), and nothing higher.
     *
     * @return array<int, string>
     */
    protected function grantableRoleSlugs(): array
    {
        $slugs = ['cell-leader', 'ministry-leader'];

        // Only a super admin can appoint (or remove) another super admin.
        if ($this->scope->isSuperAdmin()) {
            $slugs[] = 'super-admin';
        }

        return $slugs;
    }

    /** The grantable roles as pickable rows for the app. */
    protected function grantableRoles(): array
    {
        return RoleDefinition::whereIn('slug', $this->grantableRoleSlugs())
            ->where('is_active', true)
            ->get(['id', 'name', 'slug'])
            ->all();
    }

    /**
     * A member's leadership, as the app needs it to draw the section: whether
     * they already have a login, their live roles, and which roles this admin
     * can add. Only the grantable roles are marked removable — a member who is
     * also a governor shows that role, but this admin cannot strip it.
     */
    public function memberLeadership(Request $request, int $id): JsonResponse
    {
        $member = $this->scopedMember($request, $id);
        $leader = Leader::where('member_id', $member->id)->first();

        $roles = $leader
            ? $leader->leaderRoles()
                ->where('is_active', true)
                ->with(['roleDefinition:id,name,slug', 'group:id,name'])
                ->get()
                ->map(fn ($lr) => [
                    'id' => $lr->id,
                    'role_slug' => $lr->roleDefinition?->slug,
                    'role_name' => $lr->roleDefinition?->name,
                    'group_id' => $lr->group_id,
                    'group_name' => $lr->group?->name,
                    'removable' => in_array($lr->roleDefinition?->slug, $this->grantableRoleSlugs(), true),
                ])->values()->all()
            : [];

        return $this->ok([
            'has_login' => (bool) $leader,
            'username' => $leader?->username,
            'roles' => $roles,
            'grantable_roles' => $this->grantableRoles(),
        ]);
    }

    /**
     * Make a member a cell or ministry leader for one of the admin's groups.
     *
     * The first role a member is given turns them into a leader with a login;
     * the credentials come back once, in the response, for the admin to pass on
     * and are never shown again. Re-granting the same role on the same group is
     * idempotent — it does not stack, and it revives a role that was removed.
     */
    public function assignLeadershipRole(Request $request, int $id): JsonResponse
    {
        $member = $this->scopedMember($request, $id);

        // The tenant-wide super-admin role carries no group; every other role
        // is pinned to one of the admin's groups.
        $isTenantWide = $request->input('role_slug') === 'super-admin';

        $validated = $request->validate([
            'role_slug' => ['required', Rule::in($this->grantableRoleSlugs())],
            'group_id' => [Rule::requiredIf(! $isTenantWide), 'nullable', 'integer', 'exists:groups,id,deleted_at,NULL'],
        ]);

        $groupId = $isTenantWide ? null : (int) $validated['group_id'];

        // exists:groups,id proves the group is real, not that it is this admin's.
        if (! $isTenantWide) {
            abort_if(
                ! $this->scopedGroupIds($request)->contains($groupId),
                response()->json(['success' => false, 'message' => 'Group not in scope'], 403),
            );
        }

        $roleDef = RoleDefinition::where('slug', $validated['role_slug'])
            ->where('is_active', true)
            ->first();
        abort_if(! $roleDef, response()->json(['success' => false, 'message' => 'Role not available'], 422));

        $credentials = null;
        $leader = Leader::where('member_id', $member->id)->first();
        if (! $leader) {
            $username = $this->generateUsername($member);
            $password = $this->generatePassword();
            $leader = Leader::create([
                'member_id' => $member->id,
                'username' => $username,
                'password' => $password, // hashed by the model's mutator
                'is_active' => true,
            ]);
            $credentials = ['username' => $username, 'password' => $password];
        }

        $leaderRole = LeaderRole::firstOrCreate(
            [
                'leader_id' => $leader->id,
                'role_definition_id' => $roleDef->id,
                'group_id' => $groupId,
            ],
            [
                'assigned_at' => now(),
                'is_active' => true,
            ],
        );
        if (! $leaderRole->is_active) {
            $leaderRole->update(['is_active' => true, 'assigned_at' => now()]);
        }

        return $this->ok([
            'role' => [
                'id' => $leaderRole->id,
                'role_slug' => $roleDef->slug,
                'role_name' => $roleDef->name,
                'group_id' => $leaderRole->group_id,
                'removable' => true,
            ],
            // Present only when a login was just created for this member.
            'credentials' => $credentials,
        ]);
    }

    /**
     * Take back a role this admin granted. Only the grantable roles can be
     * removed here, and only when the role's group is in scope — an admin
     * cannot use this to strip a governor or reach outside their patch.
     */
    public function removeLeadershipRole(Request $request, int $id, int $leaderRoleId): JsonResponse
    {
        $member = $this->scopedMember($request, $id);
        $leader = Leader::where('member_id', $member->id)->firstOrFail();

        $leaderRole = LeaderRole::where('leader_id', $leader->id)
            ->with('roleDefinition:id,slug')
            ->findOrFail($leaderRoleId);

        abort_if(
            ! in_array($leaderRole->roleDefinition?->slug, $this->grantableRoleSlugs(), true),
            response()->json(['success' => false, 'message' => 'This role cannot be removed here'], 403),
        );

        abort_if(
            $leaderRole->group_id && ! $this->scopedGroupIds($request)->contains((int) $leaderRole->group_id),
            response()->json(['success' => false, 'message' => 'Group not in scope'], 403),
        );

        $leaderRole->delete();

        return $this->ok(['message' => 'Role removed']);
    }

    protected function generateUsername(Member $member): string
    {
        $base = Str::slug(trim($member->first_name.' '.$member->last_name), '.');
        if ($base === '') {
            $base = 'leader';
        }

        $username = $base;
        $n = 1;
        while (Leader::where('username', $username)->exists()) {
            $n++;
            $username = $base.$n;
        }

        return $username;
    }

    protected function generatePassword(): string
    {
        // Readable enough to read down a phone: a capital, some lowercase, digits.
        return Str::ucfirst(Str::lower(Str::random(5))).random_int(1000, 9999);
    }

    // ─── Submissions ──────────────────────────────────────────────────────────

    /**
     * Which of this admin's Bacentas have submitted this week, Sunday and
     * midweek, with the not-yet list. Same computation the governor dashboard
     * uses (ConstituencyAnalytics::groups), scoped to the admin's subtree.
     */
    public function submissions(Request $request): JsonResponse
    {
        // scopedGroupIds is the whole tenant for a super admin and the admin's
        // own subtree otherwise, both domain-confined. Filtering by group type
        // below means including the scope root (a governorship, never a Bacenta
        // or Sonta) changes nothing for a regular admin.
        $subtreeIds = $this->scopedGroupIds($request);

        [$weekStart, $weekEnd] = $this->currentWeekBounds();

        $bacentas = Group::whereIn('id', $subtreeIds)
            ->whereIn('group_type_id', $this->bacentaTypeIds())
            ->where('is_active', true)
            ->with(['leader.member:id,first_name,last_name'])
            ->withCount('members')
            ->orderBy('name')
            ->get();

        $thisWeek = AttendanceSummary::whereIn('group_id', $bacentas->pluck('id'))
            ->whereBetween('date', [$weekStart, $weekEnd])
            ->get()
            ->groupBy('group_id');

        $branchOf = $this->branchResolver();

        $rows = $bacentas->map(function ($g) use ($thisWeek, $branchOf) {
            $summaries = $thisWeek->get($g->id, collect());
            $sunday = $summaries->first(fn ($r) => Carbon::parse($r->date)->isSunday());
            $midweek = $summaries->first(fn ($r) => ! Carbon::parse($r->date)->isSunday());
            $leaderMember = $g->leader?->member;
            $branch = $branchOf($g->id);

            return [
                'id' => $g->id,
                'name' => $g->name,
                'members_count' => $g->members_count,
                'leader_name' => $leaderMember ? trim($leaderMember->first_name.' '.$leaderMember->last_name) : null,
                'sunday_submitted' => (bool) $sunday,
                'midweek_submitted' => (bool) $midweek,
                'branch_id' => $branch['id'] ?? null,
                'branch_name' => $branch['name'] ?? null,
            ];
        });

        // Only branches that hold one of the rows above, so the filter can
        // never name a church outside what this admin may already see.
        $branches = $rows->whereNotNull('branch_id')
            ->unique('branch_id')
            ->map(fn ($r) => ['id' => $r['branch_id'], 'name' => $r['branch_name']])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return $this->ok([
            'week_start' => Carbon::parse($weekStart)->toDateString(),
            'total' => $rows->count(),
            'sunday_submitted' => $rows->where('sunday_submitted', true)->count(),
            'midweek_submitted' => $rows->where('midweek_submitted', true)->count(),
            'branches' => $branches->all(),
            'bacentas' => $rows->values()->all(),
        ]);
    }

    /**
     * Returns fn(int $groupId): ?array{id:int,name:string}, the branch (church)
     * a group sits in.
     *
     * A branch is a church: on a tenant with a country tier (Go Church:
     * Country > Church > Stream > ... > Bacenta) it is the group directly under
     * a country; with no country tier it is the top-level group. A group with
     * no parent at all has no branch. One query for the whole tree, walked in
     * memory, because a tenant is a few hundred groups.
     */
    protected function branchResolver(): \Closure
    {
        $countryTypeId = GroupType::where('slug', 'country')->value('id');
        $groups = Group::query()->get(['id', 'name', 'parent_id', 'group_type_id'])->keyBy('id');

        return function (int $groupId) use ($groups, $countryTypeId): ?array {
            $node = $groups->get($groupId);
            if (! $node || ! $node->parent_id) {
                return null;
            }

            $guard = 50;
            while ($node->parent_id && $guard-- > 0) {
                $parent = $groups->get($node->parent_id);
                if (! $parent) {
                    break;
                }
                if ($countryTypeId && (int) $parent->group_type_id === (int) $countryTypeId) {
                    break; // $node is the church directly under its country
                }
                $node = $parent;
            }

            return ['id' => (int) $node->id, 'name' => $node->name];
        };
    }

    /** This week, Monday 00:00 to Sunday end-of-day (mirrors ConstituencyAnalytics). */
    protected function currentWeekBounds(): array
    {
        $start = Carbon::now()->startOfWeek();

        return [$start->toDateString(), $start->copy()->endOfWeek()->endOfDay()->toDateTimeString()];
    }

    protected function ok(mixed $data): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data]);
    }
}
