<?php

namespace Tests\Feature\Oversight;

use App\Filament\Pages\BenmpRegistrations;
use App\Filament\Pages\Branding;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Deleted;
use App\Filament\Pages\Oversight\Attendance;
use App\Filament\Pages\Oversight\Church;
use App\Filament\Pages\Oversight\Overview;
use App\Filament\Resources\LeaderRoleResource;
use App\Filament\Resources\LeaderRoleResource\Pages\ManageLeaderRoles;
use App\Models\AttendanceNotification;
use App\Models\AttendanceSchedule;
use App\Models\Group;
use App\Models\LeaderRole;
use App\Models\User;
use App\Services\Oversight\OversightActions;
use App\Services\Oversight\OversightReport;
use App\Support\Oversight\LeaderOptions;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\BuildsOversightFixtures;
use Tests\TestCase;

/**
 * The Overseer (a bishop): the same Oversight pages and fixes as the
 * zone-wide Oversight role, but only for the churches under their scope
 * group. Belgium (Antwerp, Brussels) is theirs; Germany (Hamburg) is not.
 */
class OverseerScopeTest extends TestCase
{
    use BuildsOversightFixtures;

    private Group $belgium;

    private array $antwerp;

    private array $brussels;

    private array $hamburg;

    private User $bishop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOversightTypes();
        $this->belgium = $this->country('Belgium');
        $this->antwerp = $this->healthyChurch('Antwerp', $this->belgium);
        $this->brussels = $this->healthyChurch('Brussels', $this->belgium);
        $this->hamburg = $this->healthyChurch('Hamburg', $this->country('Germany'));
        $this->today();
        $this->bishop = $this->overseerOf($this->belgium);
        Http::fake(['exp.host/*' => Http::response(['data' => []])]);
        Mail::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function actions(): OversightActions
    {
        return app(OversightActions::class);
    }

    // ── The data ──

    public function test_the_migration_keeps_an_existing_overseer_as_oversight(): void
    {
        $migration = require database_path('migrations/tenant/2026_12_06_160000_replace_is_overseer_with_oversight_role.php');
        $old = $this->oversight();
        $plain = $this->admin();

        // Back to the single is_overseer switch: the zone-wide login keeps it.
        $migration->down();
        $this->assertFalse(Schema::hasColumn('users', 'oversight_role'));
        $this->assertSame(1, (int) DB::table('users')->where('id', $old->id)->value('is_overseer'));
        $this->assertSame(0, (int) DB::table('users')->where('id', $plain->id)->value('is_overseer'));

        // And forward again, as it runs on a live tenant.
        $migration->up();
        $this->assertFalse(Schema::hasColumn('users', 'is_overseer'));
        $this->assertTrue($old->fresh()->isOversight());
        $this->assertFalse($old->fresh()->isOverseer());
        $this->assertNull($plain->fresh()->oversight_role);
    }

    public function test_the_role_helpers(): void
    {
        $oversight = $this->oversight();

        $this->assertTrue($oversight->isOversight());
        $this->assertFalse($oversight->isOverseer());
        $this->assertTrue($oversight->hasOversightAccess());
        $this->assertNull($oversight->oversightScopeIds());

        $this->assertTrue($this->bishop->isOverseer());
        $this->assertFalse($this->bishop->isOversight());
        $this->assertTrue($this->bishop->hasOversightAccess());
        $this->assertContains($this->antwerp['church']->id, $this->bishop->oversightScopeIds()->all());
        $this->assertNotContains($this->hamburg['church']->id, $this->bishop->oversightScopeIds()->all());

        // Neither is the group-wide admin.
        foreach ([$oversight, $this->bishop] as $user) {
            $this->actingAs($user);
            $this->assertFalse(User::currentIsFullAdmin());
            $this->assertTrue(Gate::allows('oversee'));
        }

        // An Overseer whose group went missing sees nothing, never everything.
        $this->bishop->forceFill(['scope_group_id' => null])->save();
        $this->assertSame([], $this->bishop->fresh()->oversightScopeIds()->all());
    }

    // ── The report and the pages ──

    public function test_the_report_only_holds_churches_in_scope(): void
    {
        $report = app(OversightReport::class)->scopedTo($this->bishop->oversightScopeIds());

        $overview = $report->overview();
        $this->assertEqualsCanonicalizing(['Antwerp', 'Brussels'], array_column($overview['churches'], 'name'));
        $this->assertSame(['Belgium'], array_column($overview['networks'], 'name'));
        $this->assertSame(2, $overview['totals']['churches']);
        $this->assertEqualsCanonicalizing(['Antwerp', 'Brussels'], array_column($report->attendance(), 'name'));
        $this->assertNotEmpty($report->churchSetup($this->antwerp['church']->id));

        try {
            $report->churchSetup($this->hamburg['church']->id);
            $this->fail('Hamburg opened for a Belgian Overseer');
        } catch (ModelNotFoundException) {
            $this->addToAssertionCount(1);
        }

        // Unscoped it is the whole tenant, as before.
        $this->assertCount(3, app(OversightReport::class)->scopedTo(null)->overview()['churches']);
    }

    public function test_an_overseer_over_one_church_sees_just_that_church(): void
    {
        $report = app(OversightReport::class)->scopedTo($this->antwerp['church']->allGroupIds());

        $this->assertSame(['Antwerp'], array_column($report->overview()['churches'], 'name'));
    }

    public function test_an_overseer_sees_only_their_churches_on_all_three_pages(): void
    {
        $this->actingAs($this->bishop);

        Livewire::test(Overview::class)->call('load')
            ->assertSee('Your churches: Belgium')
            ->assertSee('Antwerp')->assertSee('Brussels')
            ->assertDontSee('Hamburg')->assertDontSee('Germany');

        Livewire::test(Attendance::class)->call('load')
            ->assertSee('Your churches: Belgium')
            ->assertSee('Antwerp')->assertSee('Brussels')
            ->assertDontSee('Hamburg');

        Livewire::withQueryParams(['church' => $this->antwerp['church']->id])->test(Church::class)->call('load')
            ->assertSuccessful()
            ->assertSee('Your churches: Belgium')
            ->assertSee('Antwerp');

        Livewire::withQueryParams(['church' => $this->hamburg['church']->id])->test(Church::class)->call('load')
            ->assertNotFound();
    }

    public function test_oversight_still_sees_every_church_with_no_scope_line(): void
    {
        $this->actingAs($this->oversight());

        Livewire::test(Overview::class)->call('load')
            ->assertSee('Antwerp')->assertSee('Hamburg')
            ->assertDontSee('Your churches');

        Livewire::withQueryParams(['church' => $this->hamburg['church']->id])->test(Church::class)->call('load')
            ->assertSuccessful();
    }

    // ── The fixes ──

    private function refused(callable $call, string $what): void
    {
        try {
            $call();
            $this->fail("{$what} went through for an out-of-scope target");
        } catch (ValidationException $e) {
            $this->assertStringContainsString('is not in your churches', collect($e->errors())->flatten()->first(), $what);
        }
    }

    public function test_each_fix_refuses_a_target_outside_the_overseers_churches(): void
    {
        $this->actingAs($this->bishop);
        $hamburgBacenta = $this->hamburg['bacentas'][0];
        $hamburgLeader = $this->hamburg['pastor'];
        $antwerpUnled = $this->bacenta('Antwerp Unled', $this->antwerp['stream']);
        $hamburgMember = $this->memberOf($hamburgBacenta, ['phone_number' => null]);
        $schedules = AttendanceSchedule::count();

        $this->refused(fn () => $this->actions()->assignGroupLeader($hamburgBacenta->id, $this->antwerp['pastor']->id), 'assign to a Hamburg group');
        $this->refused(fn () => $this->actions()->assignGroupLeader($antwerpUnled->id, $hamburgLeader->id), 'assign a Hamburg leader');
        $this->refused(fn () => $this->actions()->sendLoginLink($hamburgLeader->id), 'login link to a Hamburg leader');
        $this->refused(fn () => $this->actions()->sendLoginLink([$this->antwerp['pastor']->id, $hamburgLeader->id]), 'login links including a Hamburg leader');
        $this->refused(fn () => $this->actions()->updateSchedule($this->hamburg['church']->id,
            [['day_of_week' => 0, 'start_time' => '10:00', 'end_time' => '12:00', 'role_definition_id' => $this->cellLeaderRole->id]]), 'Hamburg schedule');
        $this->refused(fn () => $this->actions()->updateSchedule($this->hamburg['stream']->id,
            [['day_of_week' => 0, 'start_time' => '10:00', 'end_time' => '12:00', 'role_definition_id' => $this->cellLeaderRole->id]]), 'Hamburg stream schedule');
        $this->refused(fn () => $this->actions()->updateMemberContact($hamburgMember->id, '+49 170 1234567', null), 'Hamburg member contact');

        // Nothing changed and nothing went out.
        $this->assertNotSame($this->antwerp['pastor']->id, $hamburgBacenta->fresh()->leader_id);
        $this->assertNull($antwerpUnled->fresh()->leader_id);
        $this->assertSame($schedules, AttendanceSchedule::count());
        $this->assertNull($hamburgMember->fresh()->phone_number);
        Mail::assertNothingSent();
        $this->assertSame(0, Activity::inLog('oversight')->count());
    }

    public function test_reminders_leave_out_bacentas_outside_the_overseers_churches(): void
    {
        $this->actingAs($this->bishop);
        $theirs = $this->antwerp['bacentas'][0];
        $other = $this->hamburg['bacentas'][0];

        $this->assertSame(1, $this->actions()->remindNotSent([$theirs->id, $other->id]));

        $this->assertTrue(AttendanceNotification::where('parent_group_id', $theirs->id)->exists());
        $this->assertFalse(AttendanceNotification::where('parent_group_id', $other->id)->exists());
    }

    public function test_each_fix_still_works_inside_the_overseers_churches(): void
    {
        $this->actingAs($this->bishop);
        $unled = $this->bacenta('Brussels Unled', $this->brussels['stream']);
        $member = $this->memberOf($unled, ['phone_number' => null]);

        $this->assertStringContainsString('now leads', $this->actions()->assignGroupLeader($unled->id, $this->brussels['pastor']->id));
        $this->assertSame($this->brussels['pastor']->id, $unled->fresh()->leader_id);
        $this->assertStringContainsString('saved', $this->actions()->updateSchedule($this->antwerp['stream']->id,
            [['day_of_week' => 0, 'start_time' => '10:00', 'end_time' => '12:30', 'role_definition_id' => $this->cellLeaderRole->id]]));
        $this->assertStringContainsString('Saved', $this->actions()->updateMemberContact($member->id, '+32 470 12 34 56', null));
        $this->assertSame('+32 470 12 34 56', $member->fresh()->phone_number);

        // Every change is logged with the bishop as causer.
        $this->assertTrue(Activity::inLog('oversight')->get()->every(fn ($a) => $a->causer?->is($this->bishop)));
    }

    public function test_the_leader_picker_only_finds_leaders_in_the_overseers_churches(): void
    {
        $this->actingAs($this->bishop);

        $found = LeaderOptions::search('Pastor');
        $this->assertArrayHasKey($this->antwerp['pastor']->id, $found);
        $this->assertArrayNotHasKey($this->hamburg['pastor']->id, $found);
        $this->assertNull(LeaderOptions::label($this->hamburg['pastor']->id));
    }

    // ── The rest of the panel ──

    public function test_an_overseer_cannot_open_anything_outside_oversight_and_roles(): void
    {
        $this->actingAs($this->bishop);

        foreach (Filament::getPanel('admin')->getPages() as $page) {
            $mayOpen = method_exists($page, 'getNavigationGroup') && $page::getNavigationGroup() === 'Oversight';
            $this->assertSame($mayOpen, $page::canAccess(), "{$page} canAccess");
        }

        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            $this->assertSame($resource === LeaderRoleResource::class, $resource::canAccess(), "{$resource} canAccess");
        }

        Livewire::test(Dashboard::class)->assertForbidden();
        Livewire::test(Branding::class)->assertForbidden();
        Livewire::test(Deleted::class)->assertForbidden();
        $this->assertFalse(BenmpRegistrations::canAccess());
    }

    public function test_people_roles_is_confined_to_the_overseers_churches(): void
    {
        $this->actingAs($this->bishop);
        $theirs = LeaderRole::where('group_id', $this->antwerp['bacentas'][0]->id)->first();
        $other = LeaderRole::where('group_id', $this->hamburg['bacentas'][0]->id)->first();

        Livewire::test(ManageLeaderRoles::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$theirs])
            ->assertCanNotSeeTableRecords([$other]);

        // And cannot hand out a role on a Hamburg group, or an admin role.
        $leader = $this->antwerp['bacentas'][0]->leader;
        Livewire::test(ManageLeaderRoles::class)
            ->callAction('create', ['leader_id' => $leader->id, 'role_definition_id' => $this->cellLeaderRole->id,
                'group_id' => $this->hamburg['bacentas'][1]->id])
            ->assertHasActionErrors(['group_id']);
        $this->assertNotContains('admin', LeaderRoleResource::grantableRoles()->pluck('slug')->all());
    }

    // ── The commands ──

    public function test_flock_overseer_needs_a_group_and_points_at_flock_oversight(): void
    {
        $user = $this->admin();

        $this->artisan('flock:overseer', ['email' => $user->email])
            ->expectsOutputToContain('flock:oversight')
            ->assertFailed();
        $this->assertNull($user->fresh()->oversight_role);

        $this->artisan('flock:overseer', ['email' => $user->email, '--group' => '99999'])->assertFailed();
        $this->assertNull($user->fresh()->oversight_role);
    }

    public function test_flock_overseer_makes_a_bishop_and_turns_it_off(): void
    {
        $user = $this->admin();

        $this->artisan('flock:overseer', ['email' => $user->email, '--group' => (string) $this->belgium->id])
            ->expectsOutputToContain('Overseer for Belgium')
            ->assertSuccessful();
        $user->refresh();
        $this->assertTrue($user->isOverseer());
        $this->assertSame($this->belgium->id, $user->scope_group_id);
        $this->assertTrue(Activity::inLog('oversight')->where('description', 'Overseer turned on for Belgium')->exists());

        // flock:oversight --off is the wrong switch for a bishop.
        $this->artisan('flock:oversight', ['email' => $user->email, '--off' => true])->assertFailed();

        $this->artisan('flock:overseer', ['email' => $user->email, '--off' => true])->assertSuccessful();
        $user->refresh();
        $this->assertNull($user->oversight_role);
        // Never widened: still confined to Belgium.
        $this->assertSame($this->belgium->id, $user->scope_group_id);
    }

    public function test_flock_oversight_refuses_a_scoped_login(): void
    {
        $country = $this->admin($this->belgium);

        foreach ([$country, $this->bishop] as $user) {
            $this->artisan('flock:oversight', ['email' => $user->email])
                ->expectsOutputToContain('flock:overseer --group='.$this->belgium->id)
                ->assertFailed();
        }

        $this->assertNull($country->fresh()->oversight_role);
        $this->assertTrue($this->bishop->fresh()->isOverseer());
    }
}
