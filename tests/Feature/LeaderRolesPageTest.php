<?php

namespace Tests\Feature;

use App\Filament\Resources\LeaderResource\Pages\EditLeader;
use App\Filament\Resources\LeaderResource\RelationManagers\LeaderRolesRelationManager;
use App\Filament\Resources\LeaderRoleResource\Pages\ManageLeaderRoles;
use App\Models\Group;
use App\Models\GroupType;
use App\Models\Leader;
use App\Models\LeaderRole;
use App\Models\Member;
use App\Models\RoleDefinition;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

/**
 * The admin Roles page: who holds which role, for which group.
 *
 * The page hands out access, so most of this is about what it must refuse.
 */
class LeaderRolesPageTest extends TestCase
{
    private Group $switzerland;

    private Group $zurich;

    private Group $geneva;

    private Group $sweden;

    private Group $stockholm;

    private RoleDefinition $cellLeader;

    private RoleDefinition $governor;

    private RoleDefinition $superAdmin;

    private RoleDefinition $benmpAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $type = GroupType::create(['name' => 'Church', 'slug' => 'church', 'level' => 1,
            'tracks_attendance' => true, 'is_active' => true]);
        $group = fn (string $name, ?Group $parent = null) => Group::create([
            'name' => $name, 'group_type_id' => $type->id, 'parent_id' => $parent?->id, 'is_active' => true,
        ]);

        $this->switzerland = $group('Switzerland');
        $this->zurich = $group('Zurich', $this->switzerland);
        $this->geneva = $group('Geneva', $this->switzerland);
        $this->sweden = $group('Sweden');
        $this->stockholm = $group('Stockholm', $this->sweden);

        $this->cellLeader = $this->roleType('Cell Leader', 'cell-leader', 40);
        $this->governor = $this->roleType('Governor', 'governor', 70);
        $this->superAdmin = $this->roleType('Super Admin', 'super-admin', 100);
        $this->benmpAdmin = RoleDefinition::firstWhere('slug', 'benmp-admin');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function roleType(string $name, string $slug, int $level): RoleDefinition
    {
        return RoleDefinition::create(['name' => $name, 'slug' => $slug, 'permission_level' => $level, 'is_active' => true]);
    }

    private function leader(string $name, ?Group $memberOf = null): Leader
    {
        $member = Member::factory()->create(['first_name' => $name, 'last_name' => 'Test']);
        if ($memberOf) {
            $member->groups()->attach($memberOf->id);
        }

        return Leader::factory()->create(['member_id' => $member->id, 'username' => strtolower($name)]);
    }

    private function give(Leader $leader, RoleDefinition $type, ?Group $group): LeaderRole
    {
        return LeaderRole::create(['leader_id' => $leader->id, 'role_definition_id' => $type->id,
            'group_id' => $group?->id, 'is_active' => true]);
    }

    private function signIn(?Group $scope = null): void
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@example.test',
            'password' => 'password', 'scope_group_id' => $scope?->id]));
    }

    public function test_the_page_needs_an_admin_login(): void
    {
        $this->withoutMiddleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class]);

        $this->get('/admin/roles')->assertRedirect('/admin/login');

        // A leader's own app login is not an admin login.
        $this->actingAs($this->leader('Anna'), 'sanctum');
        $this->app['auth']->shouldUse('web');
        $this->get('/admin/roles')->assertRedirect('/admin/login');
    }

    public function test_it_lists_each_leader_with_role_and_group(): void
    {
        $role = $this->give($this->leader('Anna'), $this->cellLeader, $this->zurich);
        $this->signIn();

        Livewire::test(ManageLeaderRoles::class)
            ->assertCanSeeTableRecords([$role])
            ->assertSee('Anna Test')->assertSee('Cell Leader')->assertSee('Zurich');
    }

    public function test_the_by_role_tab_groups_by_role_highest_first(): void
    {
        $cell = $this->give($this->leader('Anna'), $this->cellLeader, $this->zurich);
        $governor = $this->give($this->leader('Zara'), $this->governor, $this->geneva);
        $this->signIn();

        $page = Livewire::test(ManageLeaderRoles::class)
            ->assertCanSeeTableRecords([$cell, $governor], inOrder: true)
            ->set('activeTab', 'role')
            ->assertCanSeeTableRecords([$governor, $cell], inOrder: true);

        $this->assertSame('role_definition_id', $page->instance()->getTableGrouping()?->getId());
    }

    public function test_a_leader_can_be_found_by_full_name(): void
    {
        $anna = $this->give($this->leader('Anna'), $this->cellLeader, $this->zurich);
        $ben = $this->give($this->leader('Ben'), $this->cellLeader, $this->zurich);
        $this->signIn();

        Livewire::test(ManageLeaderRoles::class)
            ->searchTable('Anna Test')
            ->assertCanSeeTableRecords([$anna])->assertCanNotSeeTableRecords([$ben])
            ->searchTable('Zurich')
            ->assertCanSeeTableRecords([$anna, $ben]);
    }

    public function test_an_admin_can_give_view_change_and_remove_a_role(): void
    {
        $leader = $this->leader('Anna', $this->zurich);
        $this->signIn($this->switzerland);

        $page = Livewire::test(ManageLeaderRoles::class)
            ->callAction('create', ['leader_id' => $leader->id,
                'role_definition_id' => $this->cellLeader->id, 'group_id' => $this->zurich->id])
            ->assertHasNoActionErrors();

        $role = LeaderRole::sole();
        $this->assertTrue($role->fresh()->is_active);
        $this->assertNotNull($role->assigned_at);
        $this->assertSame($this->zurich->id, $role->group_id);

        $page->mountTableAction('view', $role)->assertSee('Anna Test')->unmountTableAction();

        $page->callTableAction('edit', $role, ['role_definition_id' => $this->governor->id, 'group_id' => $this->geneva->id])
            ->assertHasNoTableActionErrors();
        $role->refresh();
        $this->assertSame($leader->id, $role->leader_id);
        $this->assertSame($this->governor->id, $role->role_definition_id);
        $this->assertSame($this->geneva->id, $role->group_id);

        // Opening the confirmation removes nothing by itself.
        $page->mountTableAction('delete', $role)->assertSee('Remove this role?');
        $this->assertModelExists($role);
        $page->callMountedTableAction();
        $this->assertModelMissing($role);
        $this->assertModelExists($leader);
    }

    public function test_removing_warns_when_they_are_also_set_as_the_groups_leader(): void
    {
        $leader = $this->leader('Anna');
        $role = $this->give($leader, $this->cellLeader, $this->zurich);
        $this->zurich->update(['leader_id' => $leader->id]);
        $this->signIn();

        Livewire::test(ManageLeaderRoles::class)
            ->mountTableAction('delete', $role)
            ->assertSee('also set as the leader of Zurich');
    }

    public function test_the_same_role_cannot_be_given_twice(): void
    {
        $leader = $this->leader('Anna');
        $this->give($leader, $this->cellLeader, $this->zurich);
        $this->signIn();

        Livewire::test(ManageLeaderRoles::class)
            ->callAction('create', ['leader_id' => $leader->id,
                'role_definition_id' => $this->cellLeader->id, 'group_id' => $this->zurich->id])
            ->assertHasActionErrors(['role_definition_id']);
        $this->assertSame(1, LeaderRole::count());
    }

    public function test_an_ordinary_role_needs_a_group(): void
    {
        $leader = $this->leader('Anna');
        $this->signIn();

        Livewire::test(ManageLeaderRoles::class)
            ->callAction('create', ['leader_id' => $leader->id, 'role_definition_id' => $this->cellLeader->id])
            ->assertHasActionErrors(['group_id' => 'required']);
    }

    public function test_a_country_admin_only_sees_their_own_countrys_roles(): void
    {
        $mine = $this->give($this->leader('Anna'), $this->cellLeader, $this->zurich);
        $theirs = $this->give($this->leader('Sven'), $this->cellLeader, $this->stockholm);

        $bishop = $this->leader('Bishop', $this->zurich);
        $tenantWide = $this->give($bishop, $this->superAdmin, null);
        $alsoHere = $this->give($bishop, $this->governor, $this->zurich);

        // Not placed here: no group on this role, but their other one is Swedish.
        $half = $this->leader('Half');
        $this->give($half, $this->cellLeader, $this->stockholm);
        $loose = $this->give($half, $this->governor, null);

        $this->signIn($this->switzerland);
        Livewire::test(ManageLeaderRoles::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs, $tenantWide, $alsoHere, $loose]);
    }

    public function test_a_country_admin_cannot_reach_outside_their_country(): void
    {
        $anna = $this->leader('Anna', $this->zurich);
        $sven = $this->leader('Sven', $this->stockholm);
        $svens = $this->give($sven, $this->cellLeader, $this->stockholm);
        $this->signIn($this->switzerland);

        Livewire::test(ManageLeaderRoles::class)->callAction('create', ['leader_id' => $anna->id,
            'role_definition_id' => $this->cellLeader->id, 'group_id' => $this->stockholm->id])
            ->assertHasActionErrors(['group_id']);
        Livewire::test(ManageLeaderRoles::class)->callAction('create', ['leader_id' => $sven->id,
            'role_definition_id' => $this->cellLeader->id, 'group_id' => $this->zurich->id])
            ->assertHasActionErrors(['leader_id']);

        $this->assertSame([$svens->id], LeaderRole::pluck('id')->all());
    }

    public function test_a_country_admin_cannot_hand_out_or_touch_church_wide_roles(): void
    {
        $anna = $this->leader('Anna', $this->zurich);
        $existing = $this->give($this->leader('Carl'), $this->superAdmin, $this->switzerland);
        $this->signIn($this->switzerland);

        foreach ([$this->superAdmin, $this->benmpAdmin] as $type) {
            Livewire::test(ManageLeaderRoles::class)->callAction('create', ['leader_id' => $anna->id, 'role_definition_id' => $type->id,
                'whole_church' => true, 'group_id' => $this->zurich->id])
                ->assertHasActionErrors(['role_definition_id']);
        }
        Livewire::test(ManageLeaderRoles::class)->assertCanSeeTableRecords([$existing])
            ->assertTableActionHidden('edit', $existing)
            ->assertTableActionHidden('delete', $existing);

        // Nor by the other door, the Roles tab on the leader's own page.
        Livewire::test(LeaderRolesRelationManager::class, ['ownerRecord' => $anna, 'pageClass' => EditLeader::class])
            ->callTableAction('create', data: ['role_definition_id' => $this->superAdmin->id, 'whole_church' => true])
            ->assertHasTableActionErrors(['role_definition_id']);

        $this->assertSame(1, LeaderRole::count());
    }

    public function test_the_group_wide_admin_can_give_church_wide_roles_but_must_say_so(): void
    {
        $leader = $this->leader('Anna');
        $this->signIn();

        // Leaving the group blank must not quietly mean "everything".
        Livewire::test(ManageLeaderRoles::class)->callAction('create', ['leader_id' => $leader->id, 'role_definition_id' => $this->superAdmin->id])
            ->assertHasActionErrors(['group_id' => 'required']);

        Livewire::test(ManageLeaderRoles::class)->callAction('create', ['leader_id' => $leader->id,
            'role_definition_id' => $this->superAdmin->id, 'whole_church' => true])
            ->assertHasNoActionErrors();
        Livewire::test(ManageLeaderRoles::class)->callAction('create', ['leader_id' => $leader->id, 'role_definition_id' => $this->benmpAdmin->id])
            ->assertHasNoActionErrors();

        $this->assertSame([null, null], LeaderRole::pluck('group_id')->all());
        $this->assertSame(0, LeaderRole::needsFixing()->count());
    }

    /** Moving someone up to a church-wide role must not leave the old group behind. */
    public function test_changing_to_a_groupless_role_clears_the_group(): void
    {
        $role = $this->give($this->leader('Anna'), $this->cellLeader, $this->zurich);
        $this->signIn();

        Livewire::test(ManageLeaderRoles::class)
            ->callTableAction('edit', $role, ['role_definition_id' => $this->benmpAdmin->id])
            ->assertHasNoTableActionErrors();

        $this->assertNull($role->fresh()->group_id);
    }

    /** The twelve Swiss leaders: their roles still point at a deleted Zurich. */
    public function test_a_role_for_a_deleted_group_is_flagged_and_can_be_repaired_by_its_country(): void
    {
        $role = $this->give($this->leader('Anna'), $this->cellLeader, $this->zurich);
        $fine = $this->give($this->leader('Ben'), $this->cellLeader, $this->geneva);
        $this->zurich->delete();

        $this->signIn($this->sweden);
        Livewire::test(ManageLeaderRoles::class)->assertCanNotSeeTableRecords([$role]);

        auth()->user()->update(['scope_group_id' => $this->switzerland->id]);
        $this->actingAs(User::sole());

        Livewire::test(ManageLeaderRoles::class)
            ->assertCanSeeTableRecords([$role, $fine])
            ->assertSee('Group deleted')->assertSee('Zurich')
            ->set('activeTab', 'fix')
            ->assertCanSeeTableRecords([$role])->assertCanNotSeeTableRecords([$fine])
            // Saving without choosing again must not keep the dead group.
            ->callTableAction('edit', $role, [])
            ->assertHasTableActionErrors(['group_id' => 'required'])
            ->setTableActionData(['group_id' => $this->geneva->id])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame($this->geneva->id, $role->fresh()->group_id);
        $this->assertNull($role->fresh()->problem());
    }

    /** A country's super admin must not become everybody's because their group went. */
    public function test_repairing_a_country_super_admin_does_not_widen_them(): void
    {
        $role = $this->give($this->leader('Carl'), $this->superAdmin, $this->zurich);
        $this->zurich->delete();
        $this->signIn();

        Livewire::test(ManageLeaderRoles::class)
            ->callTableAction('edit', $role, [])
            ->assertHasTableActionErrors(['group_id' => 'required']);
        $this->assertSame($this->zurich->id, $role->fresh()->group_id);
    }

    public function test_leaders_with_no_role_are_pointed_out(): void
    {
        $this->leader('Anna');
        $this->signIn();

        Livewire::test(ManageLeaderRoles::class)->assertSee('1 leader has no role yet.');
    }
}
