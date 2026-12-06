<?php

namespace Tests\Feature\Oversight;

use App\Models\Group;
use App\Models\LeaderRole;
use App\Services\Oversight\OversightReport;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsOversightFixtures;
use Tests\TestCase;

class OversightReportTest extends TestCase
{
    use BuildsOversightFixtures;

    private Group $belgium;

    private Group $germany;

    private array $antwerp;

    private Group $hamburg;

    private Group $hamburgStream;

    private Group $solo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOversightTypes();

        $this->belgium = $this->country('Belgium');
        $this->germany = $this->country('Germany');
        $this->antwerp = $this->healthyChurch('Antwerp', $this->belgium);

        // Hamburg: everything wrong.
        $this->hamburg = $this->church('Hamburg', $this->germany);
        $this->hamburgStream = $this->stream('Hamburg Stream', $this->hamburg);

        // A top-level church on its own: no country, no Bacentas.
        $this->solo = $this->church('Solo Church');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function report(): OversightReport
    {
        return new OversightReport;
    }

    public function test_churches_are_groups_under_a_country_or_top_level_ones(): void
    {
        $this->today();
        $rows = collect($this->report()->overview()['churches']);

        $this->assertEqualsCanonicalizing(['Antwerp', 'Hamburg', 'Solo Church'], $rows->pluck('name')->all());
        $this->assertSame('Belgium', $rows->firstWhere('name', 'Antwerp')['network']);
        $this->assertSame($this->belgium->id, $rows->firstWhere('name', 'Antwerp')['network_id']);
        // No country: the church is its own network.
        $this->assertSame('Solo Church', $rows->firstWhere('name', 'Solo Church')['network']);
    }

    public function test_overview_totals_networks_and_worst_first(): void
    {
        $bad = $this->bacenta('Hamburg Bacenta', $this->hamburgStream);
        $this->today();

        $overview = $this->report()->overview();

        // Solo Church has nothing in it yet: not started, counted apart.
        $this->assertSame(2, $overview['totals']['churches']);
        $this->assertSame(1, $overview['totals']['not_started']);
        $this->assertSame(['red' => 1, 'amber' => 0, 'green' => 1], $overview['totals']['setup']);
        $this->assertSame(['red' => 1, 'amber' => 0, 'green' => 1], $overview['totals']['attendance']);
        $this->assertSame(['Belgium', 'Germany', 'Solo Church'], array_column($overview['networks'], 'name'));

        $first = $overview['churches'][0];
        $this->assertSame('Hamburg', $first['name']);
        $this->assertSame('red', $first['worst']);
        $this->assertSame(['No pastor', 'No admin', 'No attendance times set', '1 Bacenta has no leader'], $first['setup']['reasons']);
        $this->assertSame(0, $first['attendance']['sunday_pct']);

        $antwerp = collect($overview['churches'])->firstWhere('name', 'Antwerp');
        $this->assertSame('green', $antwerp['worst']);
        $this->assertSame(100, $antwerp['attendance']['sunday_pct']);
        $this->assertSame(100, $antwerp['attendance']['midweek_pct']);
        $this->assertSame(['state' => 'green', 'reasons' => []], $antwerp['setup']);
    }

    public function test_network_headers_count_churches_and_pool_their_bacentas(): void
    {
        $this->bacenta('Hamburg Bacenta', $this->hamburgStream);
        // A second Belgian church, no pastor (red), no midweek service,
        // one of two Bacentas sent Sunday.
        $ghent = $this->church('Ghent', $this->belgium);
        $ghentStream = $this->stream('Ghent Stream', $ghent);
        $this->schedule($ghentStream, 0);
        $this->sent($this->bacenta('Ghent A', $ghentStream, $this->person('Gus')), self::THIS_SUNDAY);
        $this->bacenta('Ghent B', $ghentStream, $this->person('Gia'));
        $this->today();

        $networks = collect($this->report()->overview()['networks'])->keyBy('name');

        $this->assertSame(['Belgium', 'Germany', 'Solo Church'], $networks->keys()->all());
        // Sunday 3 of 4 Bacentas; midweek only Antwerp's 2, both sent.
        $this->assertSame(['id' => $this->belgium->id, 'name' => 'Belgium', 'churches' => 2,
            'red' => 1, 'amber' => 0, 'green' => 1, 'grey' => 0, 'sunday_pct' => 75, 'midweek_pct' => 100], $networks['Belgium']);
        $this->assertSame(['id' => $this->germany->id, 'name' => 'Germany', 'churches' => 1,
            'red' => 1, 'amber' => 0, 'green' => 0, 'grey' => 0, 'sunday_pct' => 0, 'midweek_pct' => null], $networks['Germany']);
        $this->assertSame(1, $networks['Solo Church']['churches']);
        $this->assertNull($networks['Solo Church']['sunday_pct']);
        $this->assertNull($networks['Solo Church']['midweek_pct']);

        $churches = collect($this->report()->overview()['churches']);
        $this->assertSame(2, $churches->where('network_id', $this->belgium->id)->count());
    }

    public function test_rows_show_when_a_login_link_or_reminder_went(): void
    {
        $never = $this->person('Nina', signedIn: false);
        $this->bacenta('Two', $this->hamburgStream, $never);
        $quiet = $this->bacenta('Quiet', $this->hamburgStream, $this->person('Quinn'));
        $this->today();
        $never->forceFill(['login_link_sent_at' => '2026-12-09 10:42:00'])->save();

        DB::table('attendance_notifications')->insert([
            // Last week's reminder: does not count.
            ['parent_group_id' => $quiet->id, 'date' => '2026-12-01', 'total_attendance' => 0, 'notification_type' => 'oversight_reminder',
                'leader_id' => null, 'status' => 'sent', 'sent_at' => '2026-12-01 09:00:00', 'created_at' => now(), 'updated_at' => now()],
            ['parent_group_id' => $quiet->id, 'date' => '2026-12-08', 'total_attendance' => 0, 'notification_type' => 'oversight_reminder',
                'leader_id' => null, 'status' => 'sent', 'sent_at' => '2026-12-08 09:00:00', 'created_at' => now(), 'updated_at' => now()],
            ['parent_group_id' => $quiet->id, 'date' => '2026-12-09', 'total_attendance' => 0, 'notification_type' => 'oversight_reminder',
                'leader_id' => null, 'status' => 'sent', 'sent_at' => '2026-12-09 11:15:00', 'created_at' => now(), 'updated_at' => now()],
            // Another kind of notification: ignored.
            ['parent_group_id' => $quiet->id, 'date' => '2026-12-09', 'total_attendance' => 0, 'notification_type' => 'completion',
                'leader_id' => null, 'status' => 'sent', 'sent_at' => '2026-12-09 11:30:00', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $leaders = $this->report()->churchLeaders($this->hamburg->id);
        $row = collect($leaders['never_logged_in'])->firstWhere('leader_id', $never->id);
        $this->assertSame('2026-12-09T10:42:00+00:00', $row['login_link_sent_at']);

        $notSent = collect($this->report()->churchAttendance($this->hamburg->id)['not_sent_this_week'])->keyBy('name');
        $this->assertSame('2026-12-09T11:15:00+00:00', $notSent['Quiet']['reminded_at']);
        $this->assertNull($notSent['Two']['reminded_at']);
    }

    public function test_church_setup_lists_what_is_missing(): void
    {
        $noLeader = $this->bacenta('Altona', $this->hamburgStream);
        $empty = $this->makeGroup('Empty Bacenta', $this->bacentaType, $this->hamburgStream, $this->person('Ed'));
        $gap = $this->memberOf($noLeader, ['first_name' => 'Gina', 'last_name' => 'Gap', 'phone_number' => null, 'email' => null]);
        $this->today();

        $setup = $this->report()->churchSetup($this->hamburg->id);

        $this->assertNull($setup['pastor']);
        $this->assertNull($setup['admin']);
        $this->assertFalse($setup['schedule_set']);
        $this->assertSame(2, $setup['bacenta_count']);
        $this->assertSame([['group_id' => $noLeader->id, 'name' => 'Altona']], $setup['bacentas_without_leader']);
        $this->assertSame([['group_id' => $empty->id, 'name' => 'Empty Bacenta']], $setup['empty_groups']);
        $this->assertSame([['member_id' => $gap->id, 'name' => 'Gina Gap', 'missing' => ['phone', 'email']]], $setup['members_missing_contact']);

        $healthy = $this->report()->churchSetup($this->antwerp['church']->id);
        $this->assertSame($this->antwerp['pastor']->id, $healthy['pastor']['leader_id']);
        $this->assertSame('AntwerpPastor Test', $healthy['pastor']['name']);
        $this->assertSame($this->antwerp['admin']->id, $healthy['admin']['leader_id']);
        $this->assertTrue($healthy['schedule_set']);
        $this->assertSame(2, $healthy['bacenta_count']);
    }

    public function test_pastor_falls_back_to_a_role_and_admin_to_a_country_admin(): void
    {
        $pastor = $this->person('Paula');
        $this->role($pastor, $this->pastorRole, $this->hamburg);
        $countryAdmin = $this->person('Carl');
        $this->role($countryAdmin, $this->adminRole, $this->germany);
        $this->today();

        $setup = $this->report()->churchSetup($this->hamburg->id);

        $this->assertSame($pastor->id, $setup['pastor']['leader_id']);
        $this->assertSame($countryAdmin->id, $setup['admin']['leader_id']);
    }

    public function test_contact_gaps_alone_make_setup_amber_never_red(): void
    {
        $this->memberOf($this->antwerp['bacentas'][0], ['phone_number' => null]);
        $this->today();

        $row = collect($this->report()->overview()['churches'])->firstWhere('name', 'Antwerp');

        $this->assertSame('amber', $row['setup']['state']);
        $this->assertSame(['1 member missing phone or email'], $row['setup']['reasons']);
    }

    public function test_church_leaders_sorts_people_into_the_right_lists(): void
    {
        $off = $this->person('Olga', ['is_active' => false]);
        $never = $this->person('Nina', [], app: false, signedIn: false);
        $noApp = $this->person('Abe', [], app: false);
        $tokenOnly = $this->person('Tom', [], app: true, signedIn: false);
        $tokenOnly->createToken('api-token'); // signed in before last_login_at existed

        $b1 = $this->bacenta('One', $this->hamburgStream, $off);
        $b2 = $this->bacenta('Two', $this->hamburgStream, $never);
        $this->bacenta('Three', $this->hamburgStream, $tokenOnly);
        $b4 = $this->bacenta('Four', $this->hamburgStream);
        $this->role($noApp, $this->cellLeaderRole, $b4);
        $unled = $this->bacenta('Five', $this->hamburgStream);

        // A role on a group that was then deleted.
        $gone = $this->bacenta('Gone', $this->hamburgStream);
        $this->role($this->person('Gus'), $this->cellLeaderRole, $gone);
        $gone->delete();
        $this->today();

        $leaders = $this->report()->churchLeaders($this->hamburg->id);

        $this->assertSame([['leader_id' => $off->id, 'name' => 'Olga Test', 'group' => 'One', 'login_link_sent_at' => null]], $leaders['no_login']);
        $this->assertSame([['leader_id' => $never->id, 'name' => 'Nina Test', 'group' => 'Two', 'login_link_sent_at' => null]], $leaders['never_logged_in']);
        $this->assertSame([['leader_id' => $noApp->id, 'name' => 'Abe Test', 'group' => 'Four', 'login_link_sent_at' => null]], $leaders['no_app']);
        $this->assertSame(1, $leaders['broken_roles']);
        $this->assertContains(['group_id' => $unled->id, 'name' => 'Five'], $leaders['groups_without_leader']);
        $this->assertContains(['group_id' => $this->hamburgStream->id, 'name' => 'Hamburg Stream'], $leaders['groups_without_leader']);
        $this->assertNotContains(['group_id' => $b1->id, 'name' => 'One'], $leaders['groups_without_leader']);

        $row = collect($this->report()->overview()['churches'])->firstWhere('name', 'Hamburg');
        $this->assertSame('red', $row['leaders']['state']);
        $this->assertSame(['1 leader has no login', '1 role needs fixing', '1 leader has never signed in', '1 leader has no app'],
            $row['leaders']['reasons']);
        // Matches what People > Roles > Needs fixing shows.
        $this->assertSame(1, LeaderRole::query()->needsFixing()->count());
    }

    public function test_on_day_one_only_leaders_with_no_login_time_and_no_app_token_are_never_signed_in(): void
    {
        // last_login_at is new, so nobody has one yet.
        $used = $this->person('Uma', [], signedIn: false);
        $used->createToken('api-token')->accessToken->forceFill(['created_at' => now()->subMonths(6), 'last_used_at' => now()->subDay()])->save();
        $unused = $this->person('Ike', [], signedIn: false);
        $unused->createToken('api-token');
        $never = $this->person('Ned', [], app: false, signedIn: false);

        $this->bacenta('Uno', $this->hamburgStream, $used);
        $this->bacenta('Dos', $this->hamburgStream, $unused);
        $this->bacenta('Tres', $this->hamburgStream, $never);
        $this->today();

        $leaders = $this->report()->churchLeaders($this->hamburg->id);

        $this->assertSame([$never->id], array_column($leaders['never_logged_in'], 'leader_id'));
        $this->assertSame([], $leaders['no_app']);
    }

    public function test_leaders_light_is_amber_for_never_signed_in_only(): void
    {
        $this->bacenta('Late', $this->antwerp['stream'], $this->person('Lia', [], app: false, signedIn: false));
        $this->today();

        $row = collect($this->report()->overview()['churches'])->firstWhere('name', 'Antwerp');

        $this->assertSame('amber', $row['leaders']['state']);
    }

    public function test_attendance_light_thresholds(): void
    {
        $church = $this->church('Ten', $this->belgium);
        $stream = $this->stream('Ten Stream', $church);
        $bacentas = collect(range(1, 10))->map(fn ($i) => $this->bacenta("B{$i}", $stream, $this->person("L{$i}")));
        $this->today();

        $state = function (int $sent) use ($bacentas, $church) {
            DB::table('attendance_summaries')->delete();
            $bacentas->take($sent)->each(fn ($b) => $this->sent($b, self::THIS_SUNDAY));

            return collect($this->report()->overview()['churches'])->firstWhere('group_id', $church->id)['attendance'];
        };

        $this->assertSame(['red', 60], [$state(6)['state'], $state(6)['sunday_pct']]);
        $this->assertSame('red', $state(6)['state']);
        $this->assertSame('amber', $state(7)['state']);
        $this->assertSame('amber', $state(8)['state']);
        $this->assertSame('green', $state(9)['state']);
        $this->assertSame(['10 of 10 Bacentas sent Sunday attendance'], $state(10)['reasons']);
    }

    public function test_a_church_with_no_bacentas_has_nothing_to_send(): void
    {
        // A pastor makes it a started church; it still has no Bacentas.
        $this->solo->update(['leader_id' => $this->person('SoloPastor')->id]);
        $this->today();

        $row = collect($this->report()->overview()['churches'])->firstWhere('name', 'Solo Church');

        $this->assertSame(['state' => 'green', 'sunday_pct' => null, 'midweek_pct' => null, 'reasons' => ['No Bacentas yet']], $row['attendance']);
        $this->assertSame(0, $this->report()->churchSetup($this->solo->id)['bacenta_count']);
        $this->assertSame(['not_sent_this_week' => [], 'missed_two_plus' => []], $this->report()->churchAttendance($this->solo->id));
        $weeks = collect($this->report()->attendance())->firstWhere('name', 'Solo Church')['weeks'];
        $this->assertSame([null], array_unique(array_column($weeks, 'sunday_pct')));
    }

    public function test_with_no_midweek_service_scheduled_midweek_is_not_expected(): void
    {
        // Sunday times only, and nobody sent midweek.
        $this->schedule($this->hamburgStream, 0);
        $b = $this->bacenta('Only Sunday', $this->hamburgStream, $this->person('Sue'));
        $this->sent($b, self::THIS_SUNDAY);
        $this->today();

        $row = collect($this->report()->overview()['churches'])->firstWhere('name', 'Hamburg');
        $this->assertSame(100, $row['attendance']['sunday_pct']);
        $this->assertNull($row['attendance']['midweek_pct']);
        $this->assertSame('green', $row['attendance']['state']);
        $this->assertSame([], $this->report()->churchAttendance($this->hamburg->id)['not_sent_this_week']);
    }

    public function test_midweek_counts_when_scheduled_and_the_weaker_service_decides(): void
    {
        $this->sent($this->antwerp['bacentas'][0], '2026-12-01'); // a second midweek row changes nothing
        DB::table('attendance_summaries')->where('group_id', $this->antwerp['bacentas'][1]->id)
            ->where('date', 'like', self::THIS_MIDWEEK.'%')->delete();
        $this->today();

        $row = collect($this->report()->overview()['churches'])->firstWhere('name', 'Antwerp');

        $this->assertSame(100, $row['attendance']['sunday_pct']);
        $this->assertSame(50, $row['attendance']['midweek_pct']);
        $this->assertSame('red', $row['attendance']['state']);
        $this->assertSame([[
            'group_id' => $this->antwerp['bacentas'][1]->id, 'name' => 'Antwerp Bacenta B',
            'leader_id' => $this->antwerp['bacentas'][1]->leader_id, 'leader_name' => 'AntwerpLeaderB Test', 'service' => 'midweek',
            'reminded_at' => null,
        ]], $this->report()->churchAttendance($this->antwerp['church']->id)['not_sent_this_week']);
    }

    public function test_church_attendance_finds_bacentas_that_missed_two_weeks_or_more(): void
    {
        $leader = $this->person('Mo');
        $missing = $this->bacenta('Missing', $this->hamburgStream, $leader);
        $once = $this->bacenta('Once', $this->hamburgStream, $this->person('Ola'));
        // Sent four and three weeks back, nothing since.
        $this->sent($missing, '2026-11-15');
        $this->sent($missing, '2026-11-22');
        // Missed only this week.
        foreach (['2026-11-01', '2026-11-08', '2026-11-15', '2026-11-22', '2026-11-29'] as $sunday) {
            $this->sent($once, $sunday);
        }
        // Created last week: earlier weeks are 'none', not missed.
        Carbon::setTestNow('2026-11-24 10:00:00');
        $new = $this->bacenta('New', $this->hamburgStream, $this->person('Nell'));
        $this->today();

        $result = $this->report()->churchAttendance($this->hamburg->id);

        $this->assertSame([[
            'group_id' => $missing->id, 'name' => 'Missing', 'leader_id' => $leader->id, 'leader_name' => 'Mo Test',
            'weeks_missed' => 2, 'dots' => ['missed', 'missed', 'sent', 'sent', 'missed', 'missed'],
        ], [
            'group_id' => $new->id, 'name' => 'New', 'leader_id' => $new->leader_id, 'leader_name' => 'Nell Test',
            'weeks_missed' => 2, 'dots' => ['none', 'none', 'none', 'none', 'missed', 'missed'],
        ]], $result['missed_two_plus']);

        $this->assertEqualsCanonicalizing(['Missing', 'Once', 'New'], array_column($result['not_sent_this_week'], 'name'));
        $this->assertSame(['sunday'], array_values(array_unique(array_column($result['not_sent_this_week'], 'service'))));
    }

    public function test_attendance_gives_each_church_its_weekly_rates_oldest_first(): void
    {
        $this->today();

        $rows = collect($this->report()->attendance(3));
        $antwerp = $rows->firstWhere('name', 'Antwerp');

        $this->assertSame(['group_id', 'name', 'network_id', 'network', 'weeks'], array_keys($antwerp));
        $this->assertSame(['2026-11-16', '2026-11-23', '2026-11-30'], array_column($antwerp['weeks'], 'week_start'));
        $this->assertSame([0, 0, 100], array_column($antwerp['weeks'], 'sunday_pct'));
        $this->assertSame([0, 0, 100], array_column($antwerp['weeks'], 'midweek_pct'));
    }

    public function test_on_a_sunday_the_report_week_is_this_week(): void
    {
        Carbon::setTestNow(self::THIS_SUNDAY.' 18:00:00');
        $this->assertSame('2026-11-30', $this->report()->reportWeekStart());

        Carbon::setTestNow('2026-12-07 08:00:00'); // Monday: still last week
        $this->assertSame('2026-11-30', $this->report()->reportWeekStart());

        Carbon::setTestNow('2026-12-13 08:00:00'); // next Sunday
        $this->assertSame('2026-12-07', $this->report()->reportWeekStart());
    }

    public function test_a_church_with_nothing_in_it_is_not_started_not_red(): void
    {
        $this->today();
        $solo = collect($this->report()->overview()['churches'])->firstWhere('name', 'Solo Church');

        $this->assertSame('grey', $solo['worst']);
        $this->assertSame(['state' => 'grey', 'reasons' => ['Not started yet']], $solo['setup']);
        $this->assertSame('grey', $solo['leaders']['state']);
        $this->assertSame('grey', $solo['attendance']['state']);
        $this->assertSame(1, collect($this->report()->overview()['networks'])->firstWhere('name', 'Solo Church')['grey']);

        // One member is enough to count as started, and then the gaps show red.
        $this->memberOf($this->solo);
        $solo = collect($this->report()->overview()['churches'])->firstWhere('name', 'Solo Church');
        $this->assertSame('red', $solo['worst']);
    }

    public function test_a_church_with_only_empty_groups_is_still_started(): void
    {
        // Like Biel: Bacentas made but nobody in them yet. Those need leaders, so it stays on the list.
        $biel = $this->church('Biel', $this->germany);
        $this->bacenta('Biel Bacenta', $this->stream('Biel Stream', $biel), null, 0);
        $this->today();

        $row = collect($this->report()->overview()['churches'])->firstWhere('name', 'Biel');
        $this->assertSame('red', $row['worst']);
    }

    public function test_to_fix_lists_each_church_s_gaps_worst_first_and_drops_them_once_fixed(): void
    {
        $this->bacenta('Hamburg Bacenta', $this->hamburgStream);
        $this->today();

        $fix = $this->report()->toFix();

        $this->assertSame(['Hamburg'], array_column($fix['churches'], 'name'));
        $this->assertSame(['Antwerp'], array_column($fix['done'], 'name'));
        $this->assertSame(1, $fix['not_started']);
        $kinds = array_column($fix['churches'][0]['items'], 'kind');
        $this->assertSame(['no_pastor', 'no_admin', 'no_schedule', 'attendance', 'no_leader'], $kinds);
        $attendance = collect($fix['churches'][0]['items'])->firstWhere('kind', 'attendance');
        $this->assertSame(['sent' => 0, 'expected' => 1], ['sent' => $attendance['sent'], 'expected' => $attendance['expected']]);
        $this->assertSame(['Hamburg Bacenta'], collect($fix['churches'][0]['items'])->firstWhere('kind', 'no_leader')['names']);

        // Set the times: that item goes.
        $this->schedule($this->hamburgStream);
        $kinds = array_column($this->report()->toFix()['churches'][0]['items'], 'kind');
        $this->assertNotContains('no_schedule', $kinds);
    }

    public function test_to_fix_suggests_the_group_for_each_broken_role(): void
    {
        $church = $this->antwerp['church'];
        $choir = $this->bacenta('JE Choir', $this->antwerp['stream']);

        // Leads JE Choir and has a cell role whose group was deleted: suggest JE Choir.
        $sam = $this->person('Sam');
        $choir->update(['leader_id' => $sam->id]);
        $gone = $this->bacenta('Titus 2', $this->antwerp['stream']);
        $this->role($sam, $this->cellLeaderRole, $gone);
        $gone->delete();

        // A pastor role with no group, held by someone in Antwerp: suggest the church.
        $pat = $this->person('Pat');
        $this->memberOf($church)->update([]);
        $this->role($pat, $this->pastorRole, null);
        $this->role($pat, $this->cellLeaderRole, $choir);
        $church->update(['leader_id' => null]);
        $this->today();

        $antwerp = collect($this->report()->toFix()['churches'])->firstWhere('name', 'Antwerp');
        $items = collect($antwerp['items'])->keyBy('kind');
        $roles = collect($items['roles']['roles'])->keyBy('leader');

        $this->assertSame('JE Choir', $roles['Sam Test']['suggest']);
        $this->assertSame('its group Titus 2 was deleted', $roles['Sam Test']['problem']);
        $this->assertSame('Antwerp', $roles['Pat Test']['suggest']);
        $this->assertSame('no group picked', $roles['Pat Test']['problem']);
        // Fixing Pat's pastor role is also the answer to "No pastor".
        $this->assertSame('Pat Test', $items['no_pastor']['suggest']);
    }

    public function test_deleted_and_inactive_records_are_left_out(): void
    {
        $gone = $this->bacenta('Deleted Bacenta', $this->antwerp['stream'], $this->person('Dee'));
        $gone->delete();
        $paused = $this->bacenta('Paused', $this->antwerp['stream'], $this->person('Pat'));
        $paused->update(['is_active' => false]);
        $closed = $this->church('Closed', $this->belgium);
        $closed->update(['is_active' => false]);
        $this->today();

        $this->assertSame(2, $this->report()->churchSetup($this->antwerp['church']->id)['bacenta_count']);
        $this->assertNotContains('Closed', array_column($this->report()->overview()['churches'], 'name'));
    }

    public function test_church_methods_refuse_a_group_that_is_not_a_church(): void
    {
        $this->today();

        foreach (['churchSetup', 'churchLeaders', 'churchAttendance'] as $method) {
            foreach ([$this->belgium->id, $this->antwerp['stream']->id, 999999] as $id) {
                try {
                    $this->report()->{$method}($id);
                    $this->fail("{$method}({$id}) should have refused");
                } catch (ModelNotFoundException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
    }

    public function test_query_count_does_not_grow_with_the_number_of_churches(): void
    {
        $this->today();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $report = new OversightReport;
            $report->overview();
            $report->attendance();
            foreach (array_slice($report->overview()['churches'], 0, 3) as $c) {
                $report->churchSetup($c['group_id']);
                $report->churchLeaders($c['group_id']);
                $report->churchAttendance($c['group_id']);
            }
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $few = $count();

        Carbon::setTestNow(self::SETUP_DAY);
        for ($i = 1; $i <= 40; $i++) {
            $this->healthyChurch("Church {$i}", $i % 2 ? $this->belgium : $this->germany);
        }
        $this->today();

        $many = $count();

        $this->assertSame($few, $many, 'Oversight queries must not grow with churches');
        $this->assertLessThanOrEqual(15, $many);
    }
}
