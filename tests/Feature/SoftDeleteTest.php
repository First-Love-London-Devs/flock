<?php

namespace Tests\Feature;

use App\Filament\Pages\Deleted;
use App\Filament\Resources\GroupTypeResource\Pages\EditGroupType;
use App\Models\Attendance;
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
use App\Models\PushToken;
use App\Models\RoleDefinition;
use App\Models\Setting;
use App\Models\UnderstandingCampaign;
use App\Models\User;
use App\Support\DeletedRecords;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

/** Deleting keeps the record, and admins can see and restore their own. */
class SoftDeleteTest extends TestCase
{
    private GroupType $type;

    private RoleDefinition $role;

    private Group $zurich;

    private Group $stockholm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->type = GroupType::create(['name' => 'Church', 'slug' => 'church', 'level' => 1, 'tracks_attendance' => true, 'is_active' => true]);
        $this->role = RoleDefinition::create(['name' => 'Cell Leader', 'slug' => 'cell-leader', 'permission_level' => 40, 'is_active' => true]);
        $this->zurich = $this->group('Zurich');
        $this->stockholm = $this->group('Stockholm');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->signIn();
    }

    private function group(string $name, ?Group $parent = null): Group
    {
        return Group::create(['name' => $name, 'group_type_id' => $this->type->id, 'parent_id' => $parent?->id, 'is_active' => true]);
    }

    private function signIn(?Group $scope = null): void
    {
        $this->actingAs(User::create([
            'name' => 'Admin', 'email' => uniqid().'@example.test', 'password' => 'x', 'scope_group_id' => $scope?->id,
        ]));
    }

    private function leader(string $name, Group $group): Leader
    {
        $member = Member::create(['first_name' => $name, 'last_name' => 'Test', 'email' => "{$name}@example.test"]);
        $member->groups()->attach($group);
        $leader = Leader::create(['member_id' => $member->id, 'username' => $name, 'password' => 'secret-pass', 'is_active' => true]);
        LeaderRole::create(['leader_id' => $leader->id, 'role_definition_id' => $this->role->id, 'group_id' => $group->id, 'is_active' => true]);

        return $leader;
    }

    private function restore(string $type, $record)
    {
        return Livewire::withQueryParams(['type' => $type])->test(Deleted::class)->callTableAction('restore', $record);
    }

    public function test_every_kind_is_kept_can_be_added_again_and_restored(): void
    {
        $make = [
            'members' => fn () => Member::create(['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.test']),
            'groups' => fn () => $this->group('Basel'),
            'attendance' => fn () => AttendanceSummary::create(['group_id' => $this->zurich->id, 'date' => '2026-11-29', 'total_attendance' => 5]),
            'counts' => fn () => AttendanceCounter::create(['group_id' => $this->zurich->id, 'date' => '2026-11-29']),
            'reminders' => fn () => AttendanceSchedule::create(['stream_group_id' => $this->zurich->id, 'role_definition_id' => $this->role->id, 'day_of_week' => 0, 'start_time' => '10:00', 'end_time' => '12:00']),
            'non-members' => fn () => NonMember::create(['first_name' => 'V', 'last_name' => 'W', 'group_id' => $this->zurich->id]),
            'welcome-forms' => fn () => UnderstandingCampaign::create(['first_name' => 'V', 'last_name' => 'W', 'stream_id' => $this->zurich->id, 'attended_on' => '2026-11-29', 'street_name' => 's', 'postal_code' => 'p', 'phone_number' => '1', 're_dedicating' => false, 'first_time' => true, 'who_invited' => 'x']),
            'camp' => fn () => CampRegistration::create(['full_name' => 'C D', 'phone_number' => '1', 'email' => 'c@example.test', 'camp' => 'x', 'church' => 'Zurich', 'country' => 'CH', 'denomination' => 'x']),
            'group-types' => fn () => GroupType::create(['name' => 'Cell', 'slug' => 'cell', 'level' => 2]),
            'role-types' => fn () => RoleDefinition::create(['name' => 'Usher', 'slug' => 'usher']),
            'settings' => fn () => Setting::create(['key' => 'test_key', 'value' => '1', 'type' => 'string']),
            'leaders' => fn () => Leader::create(['member_id' => Member::firstOrCreate(['first_name' => 'L', 'last_name' => 'M'])->id, 'username' => 'lm', 'password' => 'x']),
            'roles' => fn () => LeaderRole::create(['leader_id' => Leader::firstWhere('username', 'keeper')->id, 'role_definition_id' => $this->role->id, 'group_id' => $this->stockholm->id]),
        ];
        $this->leader('keeper', $this->zurich);
        $this->assertEqualsCanonicalizing(array_keys(DeletedRecords::TYPES), array_keys($make));

        foreach ($make as $type => $create) {
            $first = $create();
            $first->delete();
            $this->assertNull($first::find($first->getKey()), "{$type} still shows");
            $this->assertNotNull($first::withTrashed()->find($first->getKey()), "{$type} was not kept");

            // The same thing can be added again.
            $create()->delete();

            Livewire::withQueryParams(['type' => $type])->test(Deleted::class)
                ->assertOk()->assertCanSeeTableRecords([$first])
                ->searchTable('zzz-no-match')->assertCanNotSeeTableRecords([$first]);

            $this->restore($type, $first)->assertNotified('Restored');
            $this->assertNotNull($first::find($first->getKey()), "{$type} was not restored");
        }
    }

    public function test_restoring_something_replaced_since_is_refused_in_plain_words(): void
    {
        $old = AttendanceSummary::create(['group_id' => $this->zurich->id, 'date' => '2026-11-29']);
        $old->delete();
        AttendanceSummary::create(['group_id' => $this->zurich->id, 'date' => '2026-11-29']);

        $this->restore('attendance', $old)->assertNotified("Can't restore this yet");
        $this->assertTrue($old->fresh()->trashed());

        $leader = $this->leader('ama', $this->zurich);
        $leader->delete();
        $this->leader('kofi', $this->zurich)->update(['username' => 'ama']);
        $this->restore('leaders', $leader)->assertNotified("Can't restore this yet");
    }

    public function test_a_member_takes_their_login_and_roles_and_brings_back_only_those(): void
    {
        $leader = $this->leader('ama', $this->zurich);
        $removedEarlier = LeaderRole::create(['leader_id' => $leader->id, 'role_definition_id' => $this->role->id, 'group_id' => $this->stockholm->id]);
        $removedEarlier->delete();
        $this->travel(5)->minutes();

        $leader->member->delete();
        $this->assertSame(0, Leader::count());
        $this->assertSame(0, LeaderRole::count());

        $this->restore('members', $leader->member)->assertNotified('Restored');
        $this->assertNotNull(Leader::find($leader->id));
        $this->assertSame([$this->zurich->id], LeaderRole::pluck('group_id')->all());
        $this->assertTrue($removedEarlier->fresh()->trashed());
    }

    public function test_a_deleted_leader_is_signed_out_and_gets_no_notifications(): void
    {
        $this->withoutMiddleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class]);
        $leader = $this->leader('ama', $this->zurich);
        $push = PushToken::create(['leader_id' => $leader->id, 'token' => 't', 'device_type' => 'ios', 'is_active' => true]);
        $login = ['username' => 'ama', 'password' => 'secret-pass'];
        auth()->logout();

        $token = $this->postJson('/api/v1/auth/login', $login)->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/v1/groups')->assertOk();

        $leader->delete();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/groups')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', $login)->assertUnprocessable();
        $this->assertFalse($push->fresh()->is_active);
    }

    public function test_deleted_attendance_keeps_its_lines_for_when_it_is_restored(): void
    {
        $member = Member::create(['first_name' => 'A', 'last_name' => 'B']);
        $summary = AttendanceSummary::create(['group_id' => $this->zurich->id, 'date' => '2026-11-29']);
        Attendance::create(['attendance_summary_id' => $summary->id, 'member_id' => $member->id, 'attended' => true, 'is_new_convert' => true]);

        $summary->delete();
        $this->assertCount(0, \App\Support\NewConvertsReport::rows('2026-01-01', '2026-12-31', null, null));

        $summary->restore();
        $this->assertCount(1, \App\Support\NewConvertsReport::rows('2026-01-01', '2026-12-31', null, null));
    }

    public function test_types_in_use_cannot_be_deleted(): void
    {
        Livewire::test(EditGroupType::class, ['record' => $this->type->id])
            ->callAction('delete')
            ->assertNotified(GroupType::IN_USE);
        $this->assertNotNull(GroupType::find($this->type->id));

        $this->leader('ama', $this->zurich);
        $this->assertFalse($this->role->delete());
    }

    public function test_an_admin_sees_and_restores_only_their_own_country(): void
    {
        $oerlikon = $this->group('Oerlikon', $this->zurich);
        $deep = $this->group('Deep', $oerlikon);
        $mine = $this->leader('ama', $deep);
        $theirs = $this->leader('sven', $this->stockholm);
        $bishop = $this->leader('bishop', $this->zurich);
        $top = RoleDefinition::create(['name' => 'Super', 'slug' => 'super', 'permission_level' => 100]);
        LeaderRole::create(['leader_id' => $bishop->id, 'role_definition_id' => $top->id]);

        foreach ([$mine, $theirs, $bishop] as $leader) {
            $leader->member->delete();
        }
        $oerlikon->delete();
        $this->stockholm->delete();
        GroupType::create(['name' => 'Cell', 'slug' => 'cell', 'level' => 2])->delete();

        $this->signIn($this->zurich);
        $seen = fn (string $type) => DeletedRecords::query($type)->pluck('id')->all();

        $this->assertSame([$mine->member_id], $seen('members'));
        $this->assertSame([$mine->id], $seen('leaders'));
        $this->assertSame([$oerlikon->id], $seen('groups'));
        $this->assertNotContains($theirs->id, LeaderRole::onlyTrashed()->whereIn('id', $seen('roles'))->pluck('leader_id'));
        $this->assertSame([], $seen('group-types'));

        try {
            $this->restore('members', $theirs->member);
        } catch (\Throwable) {
            // Filament refuses a record that is not in the table.
        }
        $this->assertTrue($theirs->member->fresh()->trashed());
    }

    public function test_a_group_with_a_deleted_leader_does_not_show_a_number(): void
    {
        $leader = $this->leader('ama', $this->zurich);
        $this->zurich->update(['leader_id' => $leader->id]);
        $leader->delete();

        Livewire::test(\App\Filament\Resources\GroupResource\Pages\EditGroup::class, ['record' => $this->zurich->id])
            ->assertFormSet(['leader_id' => null])
            ->call('save')->assertHasNoFormErrors();
    }
}
