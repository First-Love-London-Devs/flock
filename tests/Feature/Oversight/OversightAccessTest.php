<?php

namespace Tests\Feature\Oversight;

use App\Filament\Pages\Branding;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Deleted;
use App\Filament\Resources\AttendanceSummaryResource;
use App\Filament\Resources\GroupResource;
use App\Filament\Resources\GroupResource\Pages\CreateGroup;
use App\Filament\Resources\GroupResource\Pages\EditGroup;
use App\Filament\Resources\LeaderRoleResource;
use App\Filament\Resources\LeaderRoleResource\Pages\ManageLeaderRoles;
use App\Filament\Resources\MemberResource\Pages\EditMember;
use App\Models\AttendanceSummary;
use App\Models\Group;
use App\Models\LeaderRole;
use App\Models\Member;
use App\Models\RoleDefinition;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\BuildsOversightFixtures;
use Tests\TestCase;

/**
 * The Oversight role gets the Oversight pages and People > Roles, and nothing else:
 * no deleting or restoring, no attendance numbers, no groups, no settings,
 * branding, BENMP, camp or imports, no admin accounts.
 */
class OversightAccessTest extends TestCase
{
    use BuildsOversightFixtures;

    private array $antwerp;

    /** The zone-wide Oversight login (the property name predates the split). */
    private User $overseer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOversightTypes();
        $this->antwerp = $this->healthyChurch('Antwerp', $this->country('Belgium'));
        $this->today();
        $this->overseer = $this->oversight();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Pages Oversight may open: the Oversight group (Weaver's pages) and nothing else. */
    private function overseerMayOpen(string $page): bool
    {
        return method_exists($page, 'getNavigationGroup') && $page::getNavigationGroup() === 'Oversight';
    }

    public function test_every_resource_but_roles_is_closed_to_oversight(): void
    {
        Setting::set('camp_enabled', true);
        $this->actingAs($this->overseer);

        $resources = Filament::getPanel('admin')->getResources();
        $this->assertGreaterThan(10, count($resources));

        foreach ($resources as $resource) {
            $expected = $resource === LeaderRoleResource::class;
            $this->assertSame($expected, $resource::canAccess(), "{$resource} canAccess");
            if (! $expected) {
                $this->assertFalse($resource::canCreate(), "{$resource} canCreate");
            }
        }
    }

    public function test_every_custom_page_outside_oversight_is_closed_to_oversight(): void
    {
        $this->actingAs($this->overseer);

        $pages = Filament::getPanel('admin')->getPages();
        $this->assertContains(Deleted::class, $pages);
        $this->assertContains(Dashboard::class, $pages);

        foreach ($pages as $page) {
            $this->assertSame($this->overseerMayOpen($page), $page::canAccess(), "{$page} canAccess");
        }
    }

    public function test_the_full_admin_still_sees_everything(): void
    {
        $this->actingAs($this->admin());

        foreach ([GroupResource::class, AttendanceSummaryResource::class, LeaderRoleResource::class,
            \App\Filament\Resources\SettingResource::class, \App\Filament\Resources\RoleDefinitionResource::class] as $resource) {
            $this->assertTrue($resource::canAccess(), $resource);
        }
        foreach ([Deleted::class, Branding::class, Dashboard::class] as $page) {
            $this->assertTrue($page::canAccess(), $page);
        }
    }

    public function test_closed_pages_refuse_oversight_who_types_the_url(): void
    {
        $this->actingAs($this->overseer);
        $member = $this->antwerp['pastor']->member;

        Livewire::test(Deleted::class)->assertForbidden();
        Livewire::test(Branding::class)->assertForbidden();
        Livewire::test(Dashboard::class)->assertForbidden();
        Livewire::test(CreateGroup::class)->assertForbidden();
        Livewire::test(EditGroup::class, ['record' => $this->antwerp['church']->getRouteKey()])->assertForbidden();
        Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])->assertForbidden();
    }

    /** The check every Filament resource makes (filament/helpers.php authorize()). */
    private function panelAllows(User $user, string $ability, mixed $subject): bool
    {
        $this->actingAs($user);
        try {
            return \Filament\authorize($ability, $subject)->allowed();
        } catch (AuthorizationException) {
            return false;
        }
    }

    public function test_oversight_cannot_delete_restore_move_or_change_numbers(): void
    {
        $full = $this->admin();
        $group = $this->antwerp['bacentas'][0];
        $summary = AttendanceSummary::first();
        $member = Member::first();
        $gone = Member::factory()->create();
        $gone->delete();

        foreach ([
            ['create', Group::class], ['update', $group], ['delete', $group], ['restore', $group], ['forceDelete', $group],
            ['update', $summary], ['delete', $summary], ['create', AttendanceSummary::class],
            ['update', $member], ['delete', $member], ['restore', $gone], ['deleteAny', Member::class],
            ['viewAny', Setting::class], ['update', RoleDefinition::first()], ['create', User::class], ['update', $this->overseer],
        ] as [$ability, $subject]) {
            $name = is_string($subject) ? $subject : $subject::class;
            $this->assertFalse($this->panelAllows($this->overseer, $ability, $subject), "overseer {$ability} {$name}");
            $this->assertTrue($this->panelAllows($full, $ability, $subject), "full admin {$ability} {$name}");
        }

        // Roles: only give, change and remove.
        $role = LeaderRole::first();
        foreach (['viewAny', 'create', 'update', 'delete'] as $ability) {
            $this->assertTrue($this->panelAllows($this->overseer, $ability, $ability === 'viewAny' || $ability === 'create' ? LeaderRole::class : $role), $ability);
        }
        foreach (['restore', 'forceDelete', 'deleteAny', 'restoreAny', 'replicate'] as $ability) {
            $this->assertFalse($this->panelAllows($this->overseer, $ability, $role), $ability);
        }
    }

    public function test_the_oversee_gate(): void
    {
        $this->assertFalse(Gate::forUser($this->admin($this->antwerp['church']))->allows('oversee'));
        $this->assertTrue(Gate::forUser($this->admin())->allows('oversee'));
        $this->assertTrue(Gate::forUser($this->overseer)->allows('oversee'));

        // An Overseer (bishop) is let in too; the pages and fixes confine them.
        $this->assertTrue(Gate::forUser($this->overseerOf($this->antwerp['church']))->allows('oversee'));
        $this->assertFalse(Gate::forUser($this->antwerp['pastor'])->allows('oversee'));
    }

    public function test_oversight_gives_changes_and_removes_group_roles(): void
    {
        $leader = $this->person('Ria');
        $this->actingAs($this->overseer);

        $page = Livewire::test(ManageLeaderRoles::class)
            ->assertSuccessful()
            ->callAction('create', ['leader_id' => $leader->id,
                'role_definition_id' => $this->cellLeaderRole->id, 'group_id' => $this->antwerp['bacentas'][0]->id])
            ->assertHasNoActionErrors();

        $role = LeaderRole::where('leader_id', $leader->id)->sole();
        $page->callTableAction('edit', $role, ['role_definition_id' => $this->pastorRole->id, 'group_id' => $this->antwerp['church']->id])
            ->assertHasNoTableActionErrors();
        $this->assertSame($this->pastorRole->id, $role->fresh()->role_definition_id);

        $page->callTableAction('delete', $role);
        $this->assertSoftDeleted($role);

        // Each change is on record, with the Oversight login as causer.
        $logged = Activity::where('subject_type', LeaderRole::class)->where('subject_id', $role->id)->get();
        $this->assertSame(['created', 'updated', 'deleted'], $logged->pluck('event')->all());
        $this->assertTrue($logged->every(fn ($a) => $a->causer?->is($this->overseer)));
    }

    public function test_oversight_fixes_a_role_that_needs_fixing(): void
    {
        $leader = $this->person('Fix');
        $gone = $this->bacenta('Gone', $this->antwerp['stream']);
        $role = $this->role($leader, $this->cellLeaderRole, $gone);
        $gone->delete();
        $this->actingAs($this->overseer);

        Livewire::test(ManageLeaderRoles::class)
            ->set('activeTab', 'fix')
            ->assertCanSeeTableRecords([$role])
            ->callTableAction('edit', $role, ['role_definition_id' => $this->cellLeaderRole->id, 'group_id' => $this->antwerp['bacentas'][1]->id])
            ->assertHasNoTableActionErrors();

        $this->assertSame($this->antwerp['bacentas'][1]->id, $role->fresh()->group_id);
        $this->assertSame(0, LeaderRole::query()->needsFixing()->count());
    }

    public function test_oversight_cannot_hand_out_church_wide_or_admin_roles(): void
    {
        $this->actingAs($this->overseer);
        $benmp = RoleDefinition::firstWhere('slug', 'benmp-admin');

        $grantable = LeaderRoleResource::grantableRoles()->pluck('slug')->all();
        $this->assertContains('cell-leader', $grantable);
        $this->assertContains('pastor', $grantable);
        $this->assertNotContains('super-admin', $grantable);
        $this->assertNotContains('benmp-admin', $grantable);
        $this->assertNotContains('admin', $grantable);

        $leader = $this->person('Max');
        foreach ([[$this->superAdminRole, $this->antwerp['church']], [$this->adminRole, $this->antwerp['church']], [$benmp, null]] as [$type, $group]) {
            Livewire::test(ManageLeaderRoles::class)
                ->callAction('create', ['leader_id' => $leader->id, 'role_definition_id' => $type->id, 'group_id' => $group?->id])
                ->assertHasActionErrors(['role_definition_id']);
        }
        $this->assertSame(0, LeaderRole::where('leader_id', $leader->id)->count());

        // Existing church-wide and admin roles can be seen but not changed or removed.
        $super = $this->role($this->person('Sup'), $this->superAdminRole, null);
        $admin = LeaderRole::where('role_definition_id', $this->adminRole->id)->first();
        $cell = LeaderRole::where('role_definition_id', $this->cellLeaderRole->id)->first();
        foreach ([$super, $admin] as $role) {
            $this->assertFalse(LeaderRoleResource::canEdit($role));
            $this->assertFalse(LeaderRoleResource::canDelete($role));
        }
        $this->assertTrue(LeaderRoleResource::canEdit($cell));

        Livewire::test(ManageLeaderRoles::class)
            ->assertCanSeeTableRecords([$super, $admin])
            ->assertTableActionHidden('edit', $super)
            ->assertTableActionHidden('delete', $admin);

        // ... and an existing cell role cannot be turned into one.
        Livewire::test(ManageLeaderRoles::class)
            ->callTableAction('edit', $cell, ['role_definition_id' => $this->adminRole->id, 'group_id' => $cell->group_id])
            ->assertHasTableActionErrors(['role_definition_id']);
        $this->assertSame($this->cellLeaderRole->id, $cell->fresh()->role_definition_id);
    }

    public function test_the_full_admin_can_still_hand_out_admin_and_church_wide_roles(): void
    {
        $this->actingAs($this->admin());

        $grantable = LeaderRoleResource::grantableRoles()->pluck('slug')->all();

        $this->assertContains('admin', $grantable);
        $this->assertContains('super-admin', $grantable);
    }

    public function test_the_oversight_command_turns_it_on_and_off(): void
    {
        $user = $this->admin();

        $this->artisan('flock:oversight', ['email' => $user->email])->assertSuccessful();
        $this->assertTrue($user->fresh()->isOversight());
        $this->assertSame('Oversight turned on', Activity::where('log_name', 'oversight')->latest('id')->value('description'));

        $this->artisan('flock:oversight', ['email' => $user->email, '--off' => true])->assertSuccessful();
        $this->assertNull($user->fresh()->oversight_role);

        $this->artisan('flock:oversight', ['email' => 'nobody@example.test'])->assertFailed();
    }

    public function test_oversight_role_cannot_be_mass_assigned(): void
    {
        $user = User::create(['name' => 'X', 'email' => 'x@example.test', 'password' => 'password', 'oversight_role' => 'oversight']);
        $this->assertNull($user->fresh()->oversight_role);

        $user->update(['oversight_role' => 'overseer']);
        $this->assertNull($user->fresh()->oversight_role);
    }

    public function test_app_login_records_when_a_leader_last_signed_in(): void
    {
        $this->withoutMiddleware([\Stancl\Tenancy\Middleware\InitializeTenancyByDomain::class,
            \Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains::class]);
        $leader = $this->person('Lou', ['password' => 'secret-pass-1'], signedIn: false);
        $this->assertNull($leader->last_login_at);

        $this->postJson('/api/v1/auth/login', ['username' => $leader->username, 'password' => 'secret-pass-1'])->assertOk();

        $this->assertEquals(now()->toDateTimeString(), $leader->fresh()->last_login_at->toDateTimeString());
    }
}
