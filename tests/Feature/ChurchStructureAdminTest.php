<?php

namespace Tests\Feature;

use App\Filament\Resources\GroupResource\Pages\EditGroup;
use App\Filament\Resources\GroupResource\Pages\ListGroups;
use App\Filament\Resources\LeaderResource\Pages\ListLeaders;
use App\Filament\Resources\MemberResource\Pages\EditMember;
use App\Filament\Resources\MemberResource\Pages\ListMembers;
use App\Filament\Resources\NonMemberResource\Pages\ListNonMembers;
use App\Models\Attendance;
use App\Models\AttendanceSummary;
use App\Models\Group;
use App\Models\GroupType;
use App\Models\Leader;
use App\Models\LeaderRole;
use App\Models\Member;
use App\Models\NonMember;
use App\Models\NonMemberAttendance;
use App\Models\RoleDefinition;
use App\Models\User;
use App\Services\BirthdayNotificationService;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * What Switzerland asked for on the web admin, on a tree shaped like theirs:
 * country, gathering service, bacenta.
 */
class ChurchStructureAdminTest extends TestCase
{
    private Group $switzerland;

    private Group $sweden;

    private Group $zurich;

    private Group $oerlikon;

    private Group $stockholm;

    protected function setUp(): void
    {
        parent::setUp();

        $type = fn (string $name, string $slug, int $level, bool $tracks = false) => GroupType::create([
            'name' => $name, 'slug' => $slug, 'level' => $level, 'tracks_attendance' => $tracks, 'is_active' => true,
        ])->id;
        $group = fn (string $name, int $type, ?Group $parent = null) => Group::create([
            'name' => $name, 'group_type_id' => $type, 'parent_id' => $parent?->id, 'is_active' => true,
        ]);

        $country = $type('Country', 'country', 0);
        $service = $type('Gathering Service', 'gathering-service', 1);
        $bacenta = $type('Bacenta', 'bacenta', 4, true);

        $this->switzerland = $group('Switzerland', $country);
        $this->sweden = $group('Sweden', $country);
        $this->zurich = $group('Zurich', $service, $this->switzerland);
        $this->oerlikon = $group('Oerlikon', $bacenta, $this->zurich);
        $this->stockholm = $group('Stockholm', $service, $this->sweden);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::create([
            'name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'password',
            'scope_group_id' => $this->switzerland->id,
        ]));
    }

    private function member(string $first, Group ...$groups): Member
    {
        $member = Member::factory()->create(['first_name' => $first, 'last_name' => 'Test']);
        $member->groups()->attach(collect($groups)->pluck('id'));

        return $member;
    }

    private function leader(Member $member, ?Group $roleFor): Leader
    {
        $leader = Leader::factory()->create(['member_id' => $member->id, 'username' => strtolower($member->first_name)]);
        LeaderRole::create([
            'leader_id' => $leader->id, 'group_id' => $roleFor?->id, 'assigned_at' => now(), 'is_active' => true,
            'role_definition_id' => RoleDefinition::firstOrCreate(
                ['slug' => 'bacenta-leader'],
                ['name' => 'Bacenta Leader', 'permission_level' => 10, 'is_active' => true],
            )->id,
        ]);

        return $leader;
    }

    public function test_members_list_names_each_members_gathering_service(): void
    {
        $both = $this->member('Both', $this->zurich, $this->oerlikon);
        $beneath = $this->member('Beneath', $this->oerlikon);
        $above = $this->member('Above', $this->switzerland);

        Livewire::test(ListMembers::class)
            ->assertTableColumnStateSet('gathering_service', 'Zurich', $both)
            ->assertTableColumnStateSet('gathering_service', 'Zurich', $beneath)
            ->assertTableColumnStateSet('gathering_service', '', $above);
    }

    public function test_groups_can_be_filtered_by_parent_within_the_admins_country(): void
    {
        Livewire::test(ListGroups::class)
            ->filterTable('parent_id', $this->zurich->id)
            ->assertCanSeeTableRecords([$this->oerlikon])
            ->assertCanNotSeeTableRecords([$this->zurich, $this->switzerland])
            // Another country's group cannot be reached by filtering on it.
            ->filterTable('parent_id', $this->sweden->id)
            ->assertCanNotSeeTableRecords([$this->stockholm]);
    }

    public function test_a_leader_whose_roles_group_was_deleted_is_still_listed_in_their_country(): void
    {
        $old = Group::create(['name' => 'Old Zurich', 'group_type_id' => $this->zurich->group_type_id,
            'parent_id' => $this->switzerland->id, 'is_active' => true]);
        $swiss = $this->leader($this->member('Anna', $this->oerlikon), $old);
        $swede = $this->leader($this->member('Sven', $this->stockholm), $old);
        $old->delete();

        Livewire::test(ListLeaders::class)
            ->assertCanSeeTableRecords([$swiss])
            ->assertCanNotSeeTableRecords([$swede]);
    }

    public function test_edit_group_names_its_leader_and_only_offers_leaders_from_the_country(): void
    {
        $anna = $this->leader($this->member('Anna', $this->oerlikon), $this->oerlikon);
        $sven = $this->leader($this->member('Sven', $this->stockholm), $this->stockholm);
        // Already leading, though the Leaders page cannot place them here.
        $visiting = $this->leader($this->member('Vera', $this->stockholm), $this->stockholm);
        $this->oerlikon->update(['leader_id' => $visiting->id]);

        Livewire::test(EditGroup::class, ['record' => $this->oerlikon->id])
            ->assertFormFieldExists('leader_id', fn ($field) => $field->getOptions() === [
                $anna->id => 'Anna Test', $visiting->id => 'Vera Test',
            ])
            ->call('save')->assertHasNoFormErrors()
            ->fillForm(['leader_id' => $sven->id])
            ->call('save')->assertHasFormErrors(['leader_id'])
            ->fillForm(['leader_id' => $anna->id])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame($anna->id, $this->oerlikon->fresh()->leader_id);
    }

    public function test_editing_a_member_shows_no_bare_numbers_and_keeps_their_gathering_service(): void
    {
        $member = $this->member('Both', $this->zurich, $this->oerlikon);

        Livewire::test(EditMember::class, ['record' => $member->id])
            ->assertFormSet(['bacenta_groups' => [$this->oerlikon->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEqualsCanonicalizing(
            [$this->zurich->id, $this->oerlikon->id],
            $member->groups()->pluck('groups.id')->all(),
        );
    }

    public function test_a_non_member_can_be_made_a_member_with_their_attendance(): void
    {
        $taken = Member::factory()->create(['email' => 'same@example.test']);
        $taken->delete();
        $visitor = NonMember::create(['first_name' => 'Vic', 'last_name' => 'Visitor',
            'email' => 'same@example.test', 'group_id' => $this->oerlikon->id]);
        $summary = AttendanceSummary::create([
            'group_id' => $this->oerlikon->id, 'date' => '2026-12-02', 'total_attendance' => 1,
            'visitor_count' => 1, 'first_timer_count' => 1,
            'submitted_by_leader_id' => $this->leader($this->member('Anna', $this->oerlikon), $this->oerlikon)->id,
        ]);
        NonMemberAttendance::create(['attendance_summary_id' => $summary->id, 'non_member_id' => $visitor->id,
            'attended' => true, 'is_first_timer' => true]);

        Livewire::test(ListNonMembers::class)
            ->callTableAction('makeMember', $visitor)
            ->assertHasNoTableActionErrors();

        $member = Member::where('first_name', 'Vic')->sole();
        $this->assertSame([$this->oerlikon->id], $member->groups()->pluck('groups.id')->all());
        $this->assertNull($member->email);
        $this->assertTrue(Attendance::where('member_id', $member->id)->sole()->is_first_timer);
        $this->assertModelMissing($visitor);
    }

    public function test_a_non_member_cannot_be_merged_into_another_countrys_member(): void
    {
        $visitor = NonMember::create(['first_name' => 'Vic', 'last_name' => 'Visitor', 'group_id' => $this->oerlikon->id]);

        Livewire::test(ListNonMembers::class)
            ->callTableAction('mergeIntoMember', $visitor, ['member_id' => $this->member('Sven', $this->stockholm)->id])
            ->assertHasTableActionErrors(['member_id']);

        $this->assertModelExists($visitor);
    }

    public function test_upcoming_birthdays_include_everyone_beneath_the_leaders_group(): void
    {
        $leader = $this->leader($this->member('Gov', $this->switzerland), $this->zurich);
        $this->member('Soon', $this->oerlikon)->update(['date_of_birth' => now()->addDays(3)->subYears(30)]);
        $this->member('Elsewhere', $this->stockholm)->update(['date_of_birth' => now()->addDays(3)->subYears(30)]);

        $names = array_column(app(BirthdayNotificationService::class)->getUpcomingBirthdays($leader->id, 7), 'name');

        $this->assertSame(['Soon Test'], $names);
    }
}
