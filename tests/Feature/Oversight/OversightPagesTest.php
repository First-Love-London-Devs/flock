<?php

namespace Tests\Feature\Oversight;

use App\Filament\Pages\Oversight\Attendance;
use App\Filament\Pages\Oversight\Church;
use App\Filament\Pages\Oversight\OversightPage;
use App\Filament\Pages\Oversight\Overview;
use App\Filament\Pages\Oversight\ToFix;
use App\Models\Leader;
use App\Models\Member;
use App\Models\RoleDefinition;
use App\Models\User;
use App\Support\Oversight\LeaderOptions;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Fakes\FakeOversightActions;
use Tests\Fakes\FakeOversightReport;
use Tests\TestCase;

/**
 * The Oversight web admin pages, driven by the contract fakes.
 *
 * The pages only read through OversightReport and only change things through
 * OversightActions, so binding fakes for both covers the UI end to end.
 */
class OversightPagesTest extends TestCase
{
    private FakeOversightActions $fixes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixes = new FakeOversightActions;
        $this->app->instance(OversightPage::REPORT, new FakeOversightReport);
        $this->app->instance(OversightPage::ACTIONS, $this->fixes);

        // Mason's gate is the real one; this mirrors it for the fake.
        Gate::define('oversee', fn (User $user) => $user->email === 'oversight@example.test');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function oversight(): void
    {
        $this->actingAs(User::create(['name' => 'Oversight', 'email' => 'oversight@example.test', 'password' => 'secret-pass']));
    }

    private function plainAdmin(): void
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret-pass']));
    }

    public function test_pages_are_hidden_from_anyone_the_gate_refuses(): void
    {
        $this->plainAdmin();

        $this->assertFalse(Overview::canAccess());
        $this->assertFalse(Attendance::canAccess());
        $this->assertFalse(Church::canAccess());
        Livewire::test(Overview::class)->assertForbidden();
        Livewire::test(Attendance::class)->assertForbidden();
    }

    public function test_pages_stay_hidden_when_no_gate_is_defined(): void
    {
        $this->app->forgetInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        Gate::clearResolvedInstances();
        $gate = new \Illuminate\Auth\Access\Gate($this->app, fn () => auth()->user());
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class, $gate);
        $this->oversight();

        $this->assertFalse(Overview::canAccess());
    }

    public function test_oversight_sees_the_oversight_group_in_the_menu(): void
    {
        $this->oversight();

        $this->assertTrue(Overview::canAccess());
        $this->assertSame('Oversight', Overview::getNavigationGroup());
        $this->assertSame('Oversight', Attendance::getNavigationGroup());
        $this->assertFalse(Church::shouldRegisterNavigation());
    }

    public function test_overview_shows_a_loading_state_then_every_church_worst_first(): void
    {
        $this->oversight();

        $page = Livewire::test(Overview::class)->assertSee('Loading');

        $page->call('load')
            ->assertDontSee('Loading the latest')
            ->assertSeeInOrder(['Hamburg', 'Lisbon', 'Rome', 'Amsterdam'])
            ->assertSee(['Benelux', 'Germany &amp; Switzerland', 'Southern Europe'], false)
            ->assertSee('No admin')
            ->assertSee('Needs fixing')->assertSee('Needs a look')->assertSee('All good');
    }

    public function test_overview_groups_by_network_and_filters_to_one(): void
    {
        $this->oversight();

        Livewire::test(Overview::class)->call('load')
            ->call('setNetwork', 1)
            ->assertSee('Antwerp')->assertSee('Amsterdam')
            ->assertDontSee('Hamburg')->assertDontSee('Lisbon')
            ->call('setNetwork', null)
            ->assertSee('Hamburg');
    }

    public function test_each_network_header_carries_its_own_counts_and_rates(): void
    {
        $this->oversight();

        // Germany & Switzerland: Hamburg red, Zurich amber, Berlin green; Sunday 56, 92, 100.
        Livewire::test(Overview::class)->call('load')
            ->assertSeeInOrder(['Germany &amp; Switzerland', '3 churches', '1 need fixing', '1 needs a look', 'Sunday', '83%', 'Midweek', '79%'], false)
            ->assertSee('aria-expanded="true"', false)
            // A state filter hides churches but the header still counts the whole network.
            ->call('setShow', 'green')
            ->assertSeeInOrder(['Germany &amp; Switzerland', '3 churches', '1 need fixing'], false);
    }

    public function test_overview_filters_by_state_and_search(): void
    {
        $this->oversight();

        Livewire::test(Overview::class)->call('load')
            ->call('setShow', 'green')
            ->assertSee('Amsterdam')->assertDontSee('Hamburg')
            ->call('setShow', 'all')
            ->set('search', 'ham')
            ->assertSee('Hamburg')->assertDontSee('Amsterdam');
    }

    public function test_overview_links_to_the_to_fix_list(): void
    {
        $this->oversight();

        Livewire::test(Overview::class)->call('load')
            ->assertSee('Open the to-fix list')
            ->assertSee(ToFix::getUrl())
            ->assertSee('Not started');
    }

    public function test_to_fix_lists_what_is_missing_with_a_step_and_a_link(): void
    {
        $this->oversight();
        $this->assertTrue(ToFix::canAccess());

        Livewire::test(ToFix::class)->call('load')
            ->assertSee('7 things to fix in 2 churches.')
            ->assertSee('27 not started yet')
            ->assertSeeInOrder(['Hamburg', 'Antwerp'])
            // Broken roles: each one with the group to pick, and a button to Roles > Needs fixing.
            ->assertSee('2 roles need a group picked')
            ->assertSee('its group Titus 2 was deleted')
            ->assertSee('JE Choir')
            ->assertSee(Church::rolesNeedsFixingUrl(), false)
            // The pastor role answer covers "No pastor" too.
            ->assertSee("Fixing Ama Owusu's Pastor role above (set it to Hamburg) also fixes this.")
            ->assertSee('Only the main web admin can make someone an admin.')
            ->assertSee(Church::getUrl(['church' => 101, 'tab' => 'setup']))
            ->assertSee(Church::getUrl(['church' => 101, 'tab' => 'attendance']))
            ->assertSee('9 of 16 Bacentas sent Sunday attendance')
            ->assertSee('Steilshoop, Wandsbek')
            ->assertSee('All good: Amsterdam');
    }

    public function test_to_fix_says_when_nothing_is_left(): void
    {
        $this->app->instance(OversightPage::REPORT, new FakeOversightReport(empty: true));
        $this->oversight();

        Livewire::test(ToFix::class)->call('load')->assertSee('Nothing left to fix.');
    }

    public function test_to_fix_is_hidden_from_anyone_the_gate_refuses(): void
    {
        $this->plainAdmin();

        $this->assertFalse(ToFix::canAccess());
        Livewire::test(ToFix::class)->assertForbidden();
    }

    public function test_overview_has_an_empty_state(): void
    {
        $this->app->instance(OversightPage::REPORT, new FakeOversightReport(empty: true));
        $this->oversight();

        Livewire::test(Overview::class)->call('load')->assertSee('Nothing to show yet');
        Livewire::test(Attendance::class)->call('load')->assertSee('Nothing to show yet');
    }

    public function test_church_setup_tab_lists_the_gaps_by_name(): void
    {
        $this->oversight();

        Livewire::withQueryParams(['church' => 104])->test(Church::class)->call('load')
            ->assertSee('Antwerp')
            ->assertSee('Ps. Samuel Adjei')
            ->assertSee('Berchem')->assertSee('Mortsel')->assertSee('Hoboken')
            ->assertSee('Grace Nyarko')->assertSee('Phone and email')
            ->assertSee('Assign leader')->assertSee('Set schedule')->assertSee('Add phone/email');
    }

    public function test_an_unknown_church_is_not_found(): void
    {
        $this->oversight();

        Livewire::withQueryParams(['church' => 999])->test(Church::class)->call('load')->assertNotFound();
    }

    public function test_assign_leader_calls_the_action_and_toasts_its_message(): void
    {
        $this->oversight();

        Livewire::withQueryParams(['church' => 104])->test(Church::class)->call('load')
            ->callAction('assignLeader', data: ['leader_id' => 77], arguments: ['groupId' => 501, 'name' => 'Berchem'])
            ->assertHasNoActionErrors()
            ->assertNotified('Leader assigned. Login link emailed.');

        // The "send them a login link" tick starts ticked.
        $this->assertSame([['assignGroupLeader', [501, 77, true]]], $this->fixes->calls);
    }

    public function test_assign_leader_can_skip_the_login_link(): void
    {
        $this->oversight();

        Livewire::withQueryParams(['church' => 104])->test(Church::class)->call('load')
            ->mountAction('assignLeader', arguments: ['groupId' => 501, 'name' => 'Berchem'])
            ->assertActionDataSet(['send_login_link' => true])
            ->assertSee('Send them a login link by email')
            ->setActionData(['leader_id' => 77, 'send_login_link' => false])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame([['assignGroupLeader', [501, 77, false]]], $this->fixes->calls);
    }

    public function test_assign_leader_needs_a_leader_picked(): void
    {
        $this->oversight();

        Livewire::withQueryParams(['church' => 104])->test(Church::class)->call('load')
            ->callAction('assignLeader', data: ['leader_id' => null], arguments: ['groupId' => 501])
            ->assertHasActionErrors(['leader_id' => 'required']);

        $this->assertSame([], $this->fixes->calls);
    }

    public function test_the_leader_picker_finds_leaders_by_name(): void
    {
        $member = Member::factory()->create(['first_name' => 'Felix', 'last_name' => 'Amoako']);
        $leader = Leader::factory()->create(['member_id' => $member->id, 'username' => 'famoako', 'is_active' => true]);

        $this->assertSame([$leader->id => 'Felix Amoako'], LeaderOptions::search('felix am'));
        $this->assertSame('Felix Amoako', LeaderOptions::label($leader->id));
        $this->assertSame([], LeaderOptions::search('  '));
    }

    public function test_set_schedule_sends_every_service_as_a_list(): void
    {
        $this->oversight();
        $undoRepeaterFake = Repeater::fake();
        $role = RoleDefinition::create(['name' => 'Cell Leader', 'slug' => 'cell-leader-x', 'permission_level' => 40, 'is_active' => true]);

        Livewire::withQueryParams(['church' => 102])->test(Church::class)->call('load')
            ->callAction('setSchedule', data: ['services' => [
                ['day_of_week' => 0, 'start_time' => '10:30', 'end_time' => '14:00', 'role_definition_id' => $role->id],
                ['day_of_week' => 3, 'start_time' => '19:00', 'end_time' => '21:30', 'role_definition_id' => $role->id],
            ]], arguments: ['groupId' => 102])
            ->assertHasNoActionErrors()
            ->assertNotified('Schedule saved.');

        $this->assertSame([['updateSchedule', [102, [
            ['day_of_week' => 0, 'start_time' => '10:30', 'end_time' => '14:00', 'role_definition_id' => $role->id],
            ['day_of_week' => 3, 'start_time' => '19:00', 'end_time' => '21:30', 'role_definition_id' => $role->id],
        ]]]], $this->fixes->calls);
        $undoRepeaterFake();
    }

    public function test_set_schedule_wants_the_end_after_the_start(): void
    {
        $this->oversight();
        $undoRepeaterFake = Repeater::fake();
        $role = RoleDefinition::create(['name' => 'Cell Leader', 'slug' => 'cell-leader-y', 'permission_level' => 40, 'is_active' => true]);

        Livewire::withQueryParams(['church' => 102])->test(Church::class)->call('load')
            ->callAction('setSchedule', data: ['services' => [
                ['day_of_week' => 0, 'start_time' => '14:00', 'end_time' => '10:00', 'role_definition_id' => $role->id],
            ]], arguments: ['groupId' => 102])
            ->assertHasActionErrors();

        $this->assertSame([], $this->fixes->calls);
        $undoRepeaterFake();
    }

    public function test_add_contact_sends_only_what_was_filled_in(): void
    {
        $this->oversight();

        Livewire::withQueryParams(['church' => 104])->test(Church::class)->call('load')
            ->callAction('addContact', data: ['phone' => '+32 470 12 34 56', 'email' => ''], arguments: ['memberId' => 903, 'missing' => ['phone', 'email']])
            ->assertNotified('Contact details saved.');

        $this->assertSame([['updateMemberContact', [903, '+32 470 12 34 56', null]]], $this->fixes->calls);
    }

    public function test_add_contact_needs_something_filled_in(): void
    {
        $this->oversight();

        Livewire::withQueryParams(['church' => 104])->test(Church::class)->call('load')
            ->callAction('addContact', data: ['phone' => '', 'email' => ''], arguments: ['memberId' => 903, 'missing' => ['phone', 'email']])
            ->assertHasActionErrors(['phone', 'email']);

        $this->assertSame([], $this->fixes->calls);
    }

    public function test_a_refused_fix_shows_a_red_toast(): void
    {
        $this->oversight();
        $this->fixes->throw = new AuthorizationException;

        Livewire::withQueryParams(['church' => 104])->test(Church::class)->call('load')
            ->callAction('sendLoginLink', arguments: ['leaderId' => 11])
            ->assertNotified('You are not allowed to make that change.');
    }

    public function test_a_validation_problem_shows_its_message(): void
    {
        $this->oversight();
        $this->fixes->throw = ValidationException::withMessages(['email' => 'That email is already used by another member.']);

        Livewire::withQueryParams(['church' => 104])->test(Church::class)->call('load')
            ->callAction('addContact', data: ['email' => 'x@example.test'], arguments: ['memberId' => 902, 'missing' => ['email']])
            ->assertNotified('That email is already used by another member.');
    }

    public function test_leaders_tab_offers_login_links_and_points_broken_roles_at_the_roles_page(): void
    {
        $this->oversight();

        $page = Livewire::withQueryParams(['church' => 101, 'tab' => 'leaders'])->test(Church::class)->call('load')
            ->assertSee('Kwame Asante')->assertSee('No Flock login')
            ->assertSee('Nana Ampofo')->assertSee('Never logged in')
            ->assertSee('Akosua Frimpong')->assertSee('No app')
            ->assertSee('Send login link')
            ->assertSee('Needs fixing')
            ->assertSee(e(Church::rolesNeedsFixingUrl()), false)
            ->assertDontSee('password', false);

        $page->call('setWho', 'no_app')->assertDontSee('Kwame Asante')->assertSee('Akosua Frimpong');

        $page->callAction('sendLoginLink', arguments: ['leaderId' => 11, 'name' => 'Kwame Asante'])
            ->assertNotified('Login link sent.');
        $this->assertSame([['sendLoginLink', [11]]], $this->fixes->calls);
    }

    public function test_leaders_tab_shows_when_a_link_went_and_sends_to_all_who_still_need_one(): void
    {
        $this->oversight();

        $page = Livewire::withQueryParams(['church' => 101, 'tab' => 'leaders'])->test(Church::class)->call('load')
            // Efua had one today at 09:40: the time shows instead of the button.
            ->assertSee('Link sent 09:40')
            // Nana had one three days ago, so she can have another.
            ->assertSee('Last link '.now()->subDays(3)->format('j M'))
            // Kwame, Tobias and Nana; not Efua (today) and not Akosua (no app).
            ->assertSee('Send login links to all 3')
            ->assertDontSee('Ask them to install the app');

        $page->callAction('sendLoginLink', arguments: ['leaderIds' => [11, 16, 13]])
            ->assertNotified('Login links emailed to 3 leaders.');
        $this->assertSame([['sendLoginLink', [[11, 16, 13]]]], $this->fixes->calls);
    }

    public function test_the_broken_roles_link_opens_the_needs_fixing_tab(): void
    {
        $this->oversight();

        $this->assertStringContainsString('activeTab=fix', Church::rolesNeedsFixingUrl());
    }

    public function test_church_attendance_tab_shows_both_lists_with_dots(): void
    {
        $this->oversight();

        Livewire::withQueryParams(['church' => 101, 'tab' => 'attendance'])->test(Church::class)->call('load')
            ->assertSee('Altona')->assertSee('No leader')
            // Altona was reminded today; Steilshoop has no leader; Ottensen counts once for both services.
            ->assertSee('Reminded 09:12')
            ->assertSee('Remind all not sent (2)')
            ->call('setList', 'missed')
            ->assertSee('3 weeks')->assertSee('ov-dot-missed', false)->assertSee('ov-dot-none', false);
    }

    public function test_attendance_page_lists_churches_and_opens_the_slide_over(): void
    {
        $this->oversight();

        Livewire::test(Attendance::class)->call('load')
            ->assertSeeInOrder(['Lisbon', 'Hamburg'])
            ->call('openChurch', 101)
            ->assertSet('church', 101)
            ->assertDispatched('open-modal', id: 'oversight-bacentas')
            ->assertSee('Kwame Asante')
            ->call('setNetwork', 1)
            ->assertSee('Antwerp')->assertDontSee('Lisbon');
    }

    public function test_attendance_opens_the_church_named_in_the_link(): void
    {
        $this->oversight();

        Livewire::withQueryParams(['church' => 101])->test(Attendance::class)->call('load')
            ->assertDispatched('open-modal', id: 'oversight-bacentas')
            ->assertSee('Steilshoop');
    }

    public function test_remind_one_and_remind_all(): void
    {
        $this->oversight();

        Livewire::test(Attendance::class)->call('load')->call('openChurch', 101)
            ->callAction('remind', arguments: ['groupIds' => [701], 'name' => 'Altona'])
            ->assertNotified('Reminder sent to 1 leader.')
            ->callAction('remind', arguments: ['groupIds' => [701, 702, 703]])
            ->assertNotified('Reminder sent to 3 leaders.');

        $this->assertSame([['remindNotSent', [[701]]], ['remindNotSent', [[701, 702, 703]]]], $this->fixes->calls);
    }

    public function test_there_is_no_delete_restore_or_edit_attendance_button(): void
    {
        $this->oversight();

        foreach (['setup', 'leaders', 'attendance'] as $tab) {
            Livewire::withQueryParams(['church' => 101, 'tab' => $tab])->test(Church::class)->call('load')
                ->assertDontSee('Delete')->assertDontSee('Restore')->assertDontSee('Edit attendance');
        }
        Livewire::test(Overview::class)->call('load')->assertDontSee('Delete')->assertDontSee('Restore');
        Livewire::test(Attendance::class)->call('load')->call('openChurch', 101)->assertDontSee('Delete')->assertDontSee('Restore');
    }
}
