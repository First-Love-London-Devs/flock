<?php

namespace App\Services\Oversight;

use App\Models\Group;
use App\Models\GroupType;
use App\Models\Leader;
use App\Models\RoleDefinition;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the Oversight pages show: every church in reach, with a red / amber /
 * green light for its setup, its leaders and its attendance. Read only.
 *
 * Tenant-wide by default: the Oversight role looks after the whole zone (on
 * the Europe tenant that is every country, network and church at once).
 * scopedTo() narrows it for an Overseer (a bishop) to the churches inside
 * their scope group: a church is in scope when its own group id is in the
 * list, and networks follow from the churches. Callers check Gate 'oversee'
 * first and pass User::oversightScopeIds().
 *
 * WHAT COUNTS AS A CHURCH
 *   The group straight under a country group (group type slug "country"), or,
 *   on a tenant with no country tier, a top-level group. The same rule as the
 *   app's Submissions branch filter (AdminController::branchResolver). Country
 *   groups themselves are never churches. On Europe that is the gathering
 *   service under each country.
 *
 * WHAT COUNTS AS A NETWORK
 *   The church's root group: its country on a tenant with a country tier,
 *   or the church itself when it is top-level.
 *
 * WHAT COUNTS AS A BACENTA
 *   A group whose type tracks attendance and is not a Sonta/ministry type
 *   (AdminController::bacentaTypeIds), active, somewhere under the church.
 *
 * THE REPORT WEEK
 *   Monday to Sunday, the same week the app's "who has submitted" list uses.
 *   It is the week holding the most recent Sunday on or before today: on a
 *   Sunday that is this week; Monday to Saturday it is last week, so the
 *   lights are never red just because Sunday has not happened yet.
 *   A Sunday service is a summary dated on a Sunday; anything else that week
 *   is midweek (as ConstituencyAnalytics counts them).
 *
 * LIGHT RULES
 *   Setup:      red   = no pastor, no admin or no attendance schedule
 *               amber = Bacentas with no leader, empty groups, or members
 *                       missing phone/email (contact gaps alone never red)
 *   Leaders:    red   = a leader whose login is off, or a role on a deleted
 *                       group (LeaderRole::needsFixing)
 *               amber = a leader who has never signed in, or has no app
 *                       (no active push token)
 *   Attendance: by the share of the church's Bacentas that sent in the
 *               report week: red < 70%, amber 70-89%, green 90%+. Sunday is
 *               always expected. Midweek is expected only when the church has
 *               a midweek service scheduled (an active attendance schedule on
 *               one of its streams for a day other than Sunday); otherwise
 *               midweek_pct is null. When both are expected the lower decides.
 *               A church with no Bacentas (or a week before any existed) has
 *               nothing to send: green, percentages null.
 *
 * WHO COUNTS AS PASTOR / ADMIN
 *   Pastor: the church group's own leader (groups.leader_id), else the
 *   holder of the highest active non-admin role on the church group.
 *   Admin: an active "admin" role on the church or a group under it, else on
 *   a group above it (a country admin covers its churches).
 *
 * QUERIES
 *   Each table is read once per instance (groups, leaders, roles, members,
 *   tokens, schedules, summaries) and everything else is worked out in
 *   memory, so the query count does not grow with the number of churches.
 *   Use one instance per request.
 *
 * NOT STARTED
 *   A church with nothing in it yet (no groups under it, no members and no
 *   leaders or roles anywhere in it) is 'grey', "Not started", on all three
 *   lights instead of red. It is a place-holder for a church still to come,
 *   not something broken, and stays off the to-fix list.
 *
 * Every state is the string 'red', 'amber', 'green' or (not started) 'grey'.
 */
class OversightReport
{
    public const RED = 'red';

    public const AMBER = 'amber';

    public const GREEN = 'green';

    public const GREY = 'grey';

    /** Attendance thresholds, in percent of Bacentas that sent. */
    public const RED_BELOW = 70;

    public const GREEN_FROM = 90;

    /** How many weeks of dots the Bacentas slide-over shows. */
    public const DOT_WEEKS = 6;

    private const RANK = [self::RED => 0, self::AMBER => 1, self::GREEN => 2, self::GREY => 3];

    /** Loaded once per instance; every method reads from these. */
    private array $cache = [];

    /** Group ids a church must be among to show, or null for the whole tenant. */
    private ?array $scope = null;

    /**
     * A copy confined to these group ids (a scope group and everything under
     * it), or the whole tenant for null. Only churches whose own group is in
     * the list show; the church pages refuse any other church as not found.
     *
     * @param  iterable<int>|null  $groupIds
     */
    public function scopedTo(?iterable $groupIds): static
    {
        $copy = clone $this;
        $copy->cache = [];
        $copy->scope = $groupIds === null ? null : array_map('intval', collect($groupIds)->values()->all());

        return $copy;
    }

    // ─── Public contract ────────────────────────────────────────────────────

    /**
     * One line per church, worst first, plus the totals for the top cards.
     *
     * networks: one per network for the grey headers, by name. red/amber/
     * green count its churches by their worst light. sunday_pct/midweek_pct
     * are for the current report week across all the network's Bacentas
     * (not an average of church percentages); midweek counts only Bacentas
     * in churches with a midweek service, and is null if none has one.
     *
     * @return array{
     *     totals: array{
     *         churches: int,          (started churches only)
     *         not_started: int,
     *         setup: array{red: int, amber: int, green: int},
     *         leaders: array{red: int, amber: int, green: int},
     *         attendance: array{red: int, amber: int, green: int},
     *     },
     *     networks: list<array{
     *         id: int,
     *         name: string,
     *         churches: int,
     *         red: int,
     *         amber: int,
     *         green: int,
     *         grey: int,
     *         sunday_pct: ?int,
     *         midweek_pct: ?int,
     *     }>,
     *     churches: list<array{
     *         group_id: int,
     *         name: string,
     *         network_id: int,
     *         network: string,
     *         worst: 'red'|'amber'|'green'|'grey',
     *         setup: array{state: 'red'|'amber'|'green', reasons: list<string>},
     *         leaders: array{state: 'red'|'amber'|'green', reasons: list<string>},
     *         attendance: array{state: 'red'|'amber'|'green', sunday_pct: ?int, midweek_pct: ?int, reasons: list<string>},
     *     }>,
     * }
     */
    public function overview(): array
    {
        $none = [self::RED => 0, self::AMBER => 0, self::GREEN => 0];
        $totals = ['churches' => 0, 'not_started' => 0, 'setup' => $none, 'leaders' => $none, 'attendance' => $none];
        $networks = [];
        $rows = [];

        foreach ($this->churchIds() as $churchId) {
            $network = $this->network($churchId);
            $net = &$networks[$network->id];
            $net ??= ['id' => (int) $network->id, 'name' => $network->name, 'churches' => 0,
                self::RED => 0, self::AMBER => 0, self::GREEN => 0, self::GREY => 0, '_n' => 0, '_sun' => 0, '_mid_n' => 0, '_mid' => 0];
            $net['churches']++;

            if ($this->notStarted($churchId)) {
                $grey = ['state' => self::GREY, 'reasons' => ['Not started yet']];
                $rows[] = [
                    'group_id' => $churchId,
                    'name' => $this->group($churchId)->name,
                    'network_id' => $network->id,
                    'network' => $network->name,
                    'worst' => self::GREY,
                    'setup' => $grey,
                    'leaders' => $grey,
                    'attendance' => [...$grey, 'sunday_pct' => null, 'midweek_pct' => null],
                    '_reds' => 0,
                    '_ambers' => 0,
                ];
                $totals['not_started']++;
                $net[self::GREY]++;
                unset($net);

                continue;
            }

            $setup = $this->setupLight($this->buildSetup($churchId));
            $leaders = $this->leadersLight($this->buildLeaders($churchId));
            $attendance = $this->attendanceLight($churchId);

            $states = [$setup['state'], $leaders['state'], $attendance['state']];
            $worst = collect($states)->sortBy(fn ($s) => self::RANK[$s])->first();

            $rows[] = [
                'group_id' => $churchId,
                'name' => $this->group($churchId)->name,
                'network_id' => $network->id,
                'network' => $network->name,
                'worst' => $worst,
                'setup' => $setup,
                'leaders' => $leaders,
                'attendance' => $attendance,
                // Sort keys, dropped below.
                '_reds' => count(array_keys($states, self::RED, true)),
                '_ambers' => count(array_keys($states, self::AMBER, true)),
            ];

            $totals['churches']++;
            $totals['setup'][$setup['state']]++;
            $totals['leaders'][$leaders['state']]++;
            $totals['attendance'][$attendance['state']]++;
            $net[$worst]++;
            $counts = $this->weekCounts($churchId, $this->weekStarts(1)[0]);
            $net['_n'] += $counts['expected'];
            $net['_sun'] += $counts['sunday'];
            if ($counts['midweek'] !== null) {
                $net['_mid_n'] += $counts['expected'];
                $net['_mid'] += $counts['midweek'];
            }
            unset($net);
        }

        $networks = array_map(fn ($n) => [
            ...array_diff_key($n, array_flip(['_n', '_sun', '_mid_n', '_mid'])),
            'sunday_pct' => $n['_n'] ? (int) round(100 * $n['_sun'] / $n['_n']) : null,
            'midweek_pct' => $n['_mid_n'] ? (int) round(100 * $n['_mid'] / $n['_mid_n']) : null,
        ], $networks);

        usort($rows, fn ($a, $b) => [self::RANK[$a['worst']], -$a['_reds'], -$a['_ambers'], $a['name']]
            <=> [self::RANK[$b['worst']], -$b['_reds'], -$b['_ambers'], $b['name']]);

        $networks = array_values($networks);
        usort($networks, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

        return [
            'totals' => $totals,
            'networks' => $networks,
            'churches' => array_map(fn ($r) => array_diff_key($r, ['_reds' => 1, '_ambers' => 1]), $rows),
        ];
    }

    /**
     * The Setup tab for one church.
     *
     * pastor: the church group's own leader (groups.leader_id), else the
     * holder of the highest active non-admin role on the church group.
     * admin: a holder of the active "admin" role on the church or a group
     * under it, else on a group above it (a country admin covers the church).
     *
     * @return array{
     *     pastor: ?array{leader_id: int, name: string},
     *     admin: ?array{leader_id: int, name: string},
     *     schedule_set: bool,
     *     bacenta_count: int,
     *     bacentas_without_leader: list<array{group_id: int, name: string}>,
     *     empty_groups: list<array{group_id: int, name: string}>,
     *     members_missing_contact: list<array{member_id: int, name: string, missing: list<'phone'|'email'>}>,
     * }
     *
     * @throws ModelNotFoundException when $groupId is not a church
     */
    public function churchSetup(int $groupId): array
    {
        return $this->buildSetup($this->assertChurch($groupId));
    }

    /**
     * The Leaders tab for one church. "Leaders" are everyone who leads a
     * group in the church (groups.leader_id) or holds an active role on one.
     * "group" is the name of a group they lead there.
     *
     * no_login: their app login is switched off (leaders.is_active false).
     * never_logged_in: login on, but they have never signed in.
     * no_app: has signed in, but has no active push token.
     * broken_roles: roles in this church that need fixing (People > Roles >
     * Needs fixing); a deleted group is traced back to the church it sat in.
     * login_link_sent_at: when someone with oversight last emailed them a login link
     * (ISO 8601), or null.
     *
     * @return array{
     *     no_login: list<array{leader_id: int, name: string, group: string, login_link_sent_at: ?string}>,
     *     never_logged_in: list<array{leader_id: int, name: string, group: string, login_link_sent_at: ?string}>,
     *     no_app: list<array{leader_id: int, name: string, group: string, login_link_sent_at: ?string}>,
     *     broken_roles: int,
     *     groups_without_leader: list<array{group_id: int, name: string}>,
     * }
     *
     * @throws ModelNotFoundException when $groupId is not a church
     */
    public function churchLeaders(int $groupId): array
    {
        return $this->buildLeaders($this->assertChurch($groupId));
    }

    /**
     * Every church's submission rate for the last $weeks report weeks, oldest
     * first, ending with the current report week. A percentage is null when
     * nothing was expected: no Bacentas yet, or (midweek) the church has no
     * midweek service scheduled.
     *
     * @return list<array{
     *     group_id: int,
     *     name: string,
     *     network_id: int,
     *     network: string,
     *     weeks: list<array{week_start: string, sunday_pct: ?int, midweek_pct: ?int}>,
     * }>
     */
    public function attendance(int $weeks = 6): array
    {
        $weeks = max(1, min($weeks, 26));
        $starts = $this->weekStarts($weeks);

        $rows = [];
        foreach ($this->churchIds() as $churchId) {
            $network = $this->network($churchId);
            $rows[] = [
                'group_id' => $churchId,
                'name' => $this->group($churchId)->name,
                'network_id' => (int) $network->id,
                'network' => $network->name,
                'weeks' => array_map(fn (string $start) => [
                    'week_start' => $start,
                    ...$this->weekRates($churchId, $start, $weeks),
                ], $starts),
            ];
        }

        usort($rows, fn ($a, $b) => [$a['network'], $a['name']] <=> [$b['network'], $b['name']]);

        return $rows;
    }

    /**
     * The Bacentas slide-over for one church.
     *
     * not_sent_this_week: one row per Bacenta per service missing in the
     * report week (a Bacenta that sent neither appears twice). Midweek rows
     * only when the church has a midweek service scheduled. reminded_at: the
     * last "please send" reminder from Oversight since the report week began
     * (ISO 8601), or null.
     * missed_two_plus: Bacentas whose last two or more report weeks in a row
     * have no Sunday attendance. dots: the last six weeks, oldest first;
     * 'none' for a week before the Bacenta existed.
     *
     * @return array{
     *     not_sent_this_week: list<array{group_id: int, name: string, leader_id: ?int, leader_name: ?string, service: 'sunday'|'midweek', reminded_at: ?string}>,
     *     missed_two_plus: list<array{group_id: int, name: string, leader_id: ?int, leader_name: ?string, weeks_missed: int, dots: list<'sent'|'missed'|'none'>}>,
     * }
     *
     * @throws ModelNotFoundException when $groupId is not a church
     */
    public function churchAttendance(int $groupId): array
    {
        $churchId = $this->assertChurch($groupId);
        $starts = $this->weekStarts(self::DOT_WEEKS);
        $current = end($starts);
        $midweek = $this->hasMidweekService($churchId);

        $notSent = [];
        $missed = [];
        $reminded = $this->remindersSince($current);

        foreach ($this->bacentaIds($churchId) as $id) {
            $bacenta = $this->group($id);
            $leader = $this->leaderOfGroup($id);
            $base = ['group_id' => $id, 'name' => $bacenta->name,
                'leader_id' => $leader?->id, 'leader_name' => $leader ? $this->leaderName($leader) : null];

            if ($this->existedBy($id, $current)) {
                if (! $this->sent($id, $current, 'sunday')) {
                    $notSent[] = [...$base, 'service' => 'sunday', 'reminded_at' => $reminded[$id] ?? null];
                }
                if ($midweek && ! $this->sent($id, $current, 'midweek')) {
                    $notSent[] = [...$base, 'service' => 'midweek', 'reminded_at' => $reminded[$id] ?? null];
                }
            }

            $dots = array_map(fn (string $start) => ! $this->existedBy($id, $start)
                ? 'none'
                : ($this->sent($id, $start, 'sunday') ? 'sent' : 'missed'), $starts);

            $run = 0;
            foreach (array_reverse($dots) as $dot) {
                if ($dot !== 'missed') {
                    break;
                }
                $run++;
            }

            if ($run >= 2) {
                $missed[] = [...$base, 'weeks_missed' => $run, 'dots' => $dots];
            }
        }

        usort($notSent, fn ($a, $b) => [$a['name'], $a['service'] === 'midweek'] <=> [$b['name'], $b['service'] === 'midweek']);
        usort($missed, fn ($a, $b) => [-$a['weeks_missed'], $a['name']] <=> [-$b['weeks_missed'], $b['name']]);

        return ['not_sent_this_week' => $notSent, 'missed_two_plus' => $missed];
    }

    /**
     * The to-fix list: for every started church that is not all good, what is
     * missing, worst first, so the page can say exactly what to do and link to
     * where it is done. Worked out from live data each time, so an item drops
     * off as soon as it is fixed.
     *
     * Each item has a kind the page turns into words and a link:
     *   roles        roles that need fixing; roles lists each one with a
     *                suggested group (null when nobody can tell)
     *   no_pastor    no pastor; suggest is a broken role that would fix it
     *   no_admin     no admin
     *   no_schedule  no attendance times
     *   no_login     leaders whose login is off (people lists them)
     *   attendance   Bacentas that have not sent this week (count of expected)
     *   no_leader    Bacentas with no leader (groups lists them)
     *   never_signed_in, no_app   leaders not yet using the app
     *   empty_groups, missing_contact   smaller gaps
     *
     * @return array{
     *     churches: list<array{group_id: int, name: string, network: string, worst: 'red'|'amber',
     *         items: list<array{kind: string, severity: 'red'|'amber', count: int, names?: list<string>,
     *             roles?: list<array{role_id: int, leader: string, role: string, problem: string, suggest: ?string}>,
     *             suggest?: ?string, sent?: int, expected?: int}>}>,
     *     done: list<array{group_id: int, name: string, network: string}>,
     *     not_started: int,
     * }
     */
    public function toFix(): array
    {
        $overview = $this->overview();
        $brokenRoles = $this->brokenRoleDetails();
        $churches = [];
        $done = [];

        foreach ($overview['churches'] as $row) {
            if ($row['worst'] === self::GREY) {
                continue;
            }
            $base = ['group_id' => $row['group_id'], 'name' => $row['name'], 'network' => $row['network']];
            if ($row['worst'] === self::GREEN) {
                $done[] = $base;

                continue;
            }

            $id = $row['group_id'];
            $setup = $this->buildSetup($id);
            $leaders = $this->buildLeaders($id);
            $roles = $brokenRoles[$id] ?? [];
            $names = fn (array $list, string $key = 'name') => array_map(fn ($r) => $r[$key], $list);
            $items = [];

            if ($roles) {
                $items[] = ['kind' => 'roles', 'severity' => self::RED, 'count' => count($roles), 'roles' => $roles];
            }
            if (! $setup['pastor']) {
                $pastorFix = collect($roles)->first(fn ($r) => $r['pastoral'] && $r['suggest'] === $row['name']);
                $items[] = ['kind' => 'no_pastor', 'severity' => self::RED, 'count' => 1,
                    'suggest' => $pastorFix ? $pastorFix['leader'] : null];
            }
            if (! $setup['admin']) {
                $items[] = ['kind' => 'no_admin', 'severity' => self::RED, 'count' => 1];
            }
            if (! $setup['schedule_set']) {
                $items[] = ['kind' => 'no_schedule', 'severity' => self::RED, 'count' => 1];
            }
            if ($leaders['no_login']) {
                $items[] = ['kind' => 'no_login', 'severity' => self::RED, 'count' => count($leaders['no_login']),
                    'names' => $names($leaders['no_login'])];
            }
            if (in_array($row['attendance']['state'], [self::RED, self::AMBER], true)) {
                $counts = $this->weekCounts($id, $this->weekStarts(1)[0]);
                $items[] = ['kind' => 'attendance', 'severity' => $row['attendance']['state'],
                    'count' => $counts['expected'] - $counts['sunday'],
                    'sent' => $counts['sunday'], 'expected' => $counts['expected']];
            }
            if ($setup['bacentas_without_leader']) {
                $items[] = ['kind' => 'no_leader', 'severity' => self::AMBER, 'count' => count($setup['bacentas_without_leader']),
                    'names' => $names($setup['bacentas_without_leader'])];
            }
            if ($leaders['never_logged_in']) {
                $items[] = ['kind' => 'never_signed_in', 'severity' => self::AMBER, 'count' => count($leaders['never_logged_in']),
                    'names' => $names($leaders['never_logged_in'])];
            }
            if ($leaders['no_app']) {
                $items[] = ['kind' => 'no_app', 'severity' => self::AMBER, 'count' => count($leaders['no_app']),
                    'names' => $names($leaders['no_app'])];
            }
            if ($setup['empty_groups']) {
                $items[] = ['kind' => 'empty_groups', 'severity' => self::AMBER, 'count' => count($setup['empty_groups']),
                    'names' => $names($setup['empty_groups'])];
            }
            if ($setup['members_missing_contact']) {
                $items[] = ['kind' => 'missing_contact', 'severity' => self::AMBER, 'count' => count($setup['members_missing_contact'])];
            }

            $churches[] = [...$base, 'worst' => $row['worst'], 'items' => $items];
        }

        return ['churches' => $churches, 'done' => $done, 'not_started' => $overview['totals']['not_started']];
    }

    /**
     * Not started: no active group under the church, no active member in it,
     * and nobody leading it or holding an active role in it.
     */
    private function notStarted(int $churchId): bool
    {
        $tree = $this->subtree($churchId);

        foreach ($tree as $id) {
            if ($id !== $churchId && $this->group($id)->is_active) {
                return false;
            }
            if ($this->liveLeader($this->group($id)->leader_id)) {
                return false;
            }
            foreach ($this->membersOf($id) as $m) {
                if ($m->is_active) {
                    return false;
                }
            }
            foreach ($this->rolesOn($id) as $r) {
                if ($r->is_active && $this->liveLeader($r->leader_id)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Every role that needs fixing, by church (the same rule and the same
     * church as brokenRoleCounts), with who holds it, what is wrong and the
     * group it most likely belongs on: the church itself for a pastor role,
     * else the one group the holder already leads in that church.
     *
     * @return array<int, list<array{role_id: int, leader: string, role: string, problem: string, suggest: ?string, pastoral: bool}>>
     */
    private function brokenRoleDetails(): array
    {
        $out = [];
        foreach ($this->roles() as $r) {
            if ($r->group_id !== null && $this->liveGroup($r->group_id)) {
                continue;
            }
            if ($r->group_id === null && $r->church_wide) {
                continue;
            }

            $churches = $r->group_id !== null
                ? array_filter([$this->churchOfDeleted((int) $r->group_id)])
                : $this->churchesOfLeader((int) $r->leader_id);

            $leader = $this->liveLeader($r->leader_id);
            $deleted = $r->group_id !== null ? $this->allGroups()->get($r->group_id) : null;
            $pastoral = str_contains(strtolower((string) $r->slug), 'pastor');

            foreach (array_unique($churches) as $churchId) {
                $out[$churchId][] = [
                    'role_id' => (int) $r->id,
                    'leader' => $leader ? $this->leaderName($leader) : 'Unknown leader',
                    'role' => $r->role_name ?: 'Role',
                    'problem' => $deleted ? 'its group '.trim($deleted->name).' was deleted' : 'no group picked',
                    'suggest' => $pastoral
                        ? trim($this->group($churchId)->name)
                        : $this->onlyGroupLedIn((int) $r->leader_id, $churchId, (int) $r->id),
                    'pastoral' => $pastoral,
                ];
            }
        }

        foreach ($out as &$list) {
            usort($list, fn ($a, $b) => strnatcasecmp($a['leader'], $b['leader']));
        }

        return $out;
    }

    /** The name of the one group a leader leads in a church (by group or another role), or null if none or several. */
    private function onlyGroupLedIn(int $leaderId, int $churchId, int $exceptRoleId): ?string
    {
        $groups = [];
        foreach ($this->subtree($churchId) as $id) {
            if ($this->group($id)->leader_id === $leaderId) {
                $groups[$id] = true;
            }
            foreach ($this->rolesOn($id) as $r) {
                if ($r->leader_id === $leaderId && $r->is_active && (int) $r->id !== $exceptRoleId) {
                    $groups[$id] = true;
                }
            }
        }

        return count($groups) === 1 ? trim($this->group(array_key_first($groups))->name) : null;
    }

    /**
     * Whether a group is a church by the rule above. For the actions and
     * pages that take a church id.
     */
    public function isChurch(int $groupId): bool
    {
        return in_array($groupId, $this->churchIds(), true);
    }

    /** Monday of the current report week, 'Y-m-d'. */
    public function reportWeekStart(): string
    {
        $starts = $this->weekStarts(1);

        return $starts[0];
    }

    // ─── Setup ──────────────────────────────────────────────────────────────

    private function buildSetup(int $churchId): array
    {
        $tree = $this->subtree($churchId);
        $below = array_values(array_diff($tree, [$churchId]));

        $bacentas = $this->bacentaIds($churchId);
        $withoutLeader = array_values(array_filter($bacentas, fn ($id) => ! $this->leaderOfGroup($id)));

        $empty = array_values(array_filter($below, fn ($id) => $this->group($id)->is_active
            && ! $this->activeChildren($id) && empty($this->membersOf($id))));

        $missing = [];
        foreach ($tree as $id) {
            foreach ($this->membersOf($id) as $m) {
                if (isset($missing[$m->id]) || ! $m->is_active) {
                    continue;
                }
                $gaps = array_values(array_filter([
                    blank($m->phone_number) ? 'phone' : null,
                    blank($m->email) ? 'email' : null,
                ]));
                if ($gaps) {
                    $missing[$m->id] = ['member_id' => (int) $m->id,
                        'name' => trim($m->first_name.' '.$m->last_name), 'missing' => $gaps];
                }
            }
        }
        $missing = array_values($missing);
        usort($missing, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

        return [
            'pastor' => $this->person($this->pastorOf($churchId)),
            'admin' => $this->person($this->adminOf($churchId)),
            'schedule_set' => $this->schedulesIn($churchId)->isNotEmpty(),
            'bacenta_count' => count($bacentas),
            'bacentas_without_leader' => $this->groupList($withoutLeader),
            'empty_groups' => $this->groupList($empty),
            'members_missing_contact' => $missing,
        ];
    }

    private function setupLight(array $setup): array
    {
        $red = array_values(array_filter([
            $setup['pastor'] ? null : 'No pastor',
            $setup['admin'] ? null : 'No admin',
            $setup['schedule_set'] ? null : 'No attendance times set',
        ]));
        $amber = array_values(array_filter([
            $this->count(count($setup['bacentas_without_leader']), 'Bacenta has no leader', 'Bacentas have no leader'),
            $this->count(count($setup['empty_groups']), 'empty group', 'empty groups'),
            $this->count(count($setup['members_missing_contact']), 'member missing phone or email', 'members missing phone or email'),
        ]));

        return $this->light($red, $amber);
    }

    private function pastorOf(int $churchId): ?object
    {
        if ($leader = $this->liveLeader($this->group($churchId)->leader_id)) {
            return $leader;
        }

        $role = collect($this->rolesOn($churchId))
            ->filter(fn ($r) => $r->is_active && $r->slug !== 'admin' && $this->liveLeader($r->leader_id))
            ->sortByDesc('permission_level')
            ->first();

        return $role ? $this->liveLeader($role->leader_id) : null;
    }

    private function adminOf(int $churchId): ?object
    {
        $places = [...$this->subtree($churchId), ...$this->ancestorIds($churchId)];

        foreach ($places as $groupId) {
            foreach ($this->rolesOn($groupId) as $r) {
                if ($r->is_active && $r->slug === 'admin' && ($leader = $this->liveLeader($r->leader_id))) {
                    return $leader;
                }
            }
        }

        return null;
    }

    // ─── Leaders ────────────────────────────────────────────────────────────

    private function buildLeaders(int $churchId): array
    {
        $tree = $this->subtree($churchId);

        // leader id => name of a group they lead here (led groups first).
        $leads = [];
        foreach ($tree as $id) {
            $leaderId = $this->group($id)->leader_id;
            if ($leaderId && $this->liveLeader($leaderId) && ! isset($leads[$leaderId])) {
                $leads[$leaderId] = $this->group($id)->name;
            }
        }
        foreach ($tree as $id) {
            foreach ($this->rolesOn($id) as $r) {
                if ($r->is_active && $this->liveLeader($r->leader_id) && ! isset($leads[$r->leader_id])) {
                    $leads[$r->leader_id] = $this->group($id)->name;
                }
            }
        }

        $lists = ['no_login' => [], 'never_logged_in' => [], 'no_app' => []];
        foreach ($leads as $leaderId => $groupName) {
            $leader = $this->liveLeader($leaderId);
            $row = ['leader_id' => (int) $leaderId, 'name' => $this->leaderName($leader), 'group' => $groupName,
                'login_link_sent_at' => $this->iso($leader->login_link_sent_at)];

            $signedIn = $this->lastSignedInAt($leader) !== null;

            if (! $leader->is_active) {
                $lists['no_login'][] = $row;
            } elseif (! $signedIn) {
                $lists['never_logged_in'][] = $row;
            } elseif (! isset($this->pushHolders()[$leaderId])) {
                $lists['no_app'][] = $row;
            }
        }
        foreach ($lists as &$list) {
            usort($list, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));
        }
        unset($list);

        $withoutLeader = array_values(array_filter(array_diff($tree, [$churchId]),
            fn ($id) => $this->group($id)->is_active && ! $this->leaderOfGroup($id)));

        return [
            ...$lists,
            'broken_roles' => $this->brokenRoleCounts()[$churchId] ?? 0,
            'groups_without_leader' => $this->groupList($withoutLeader),
        ];
    }

    private function leadersLight(array $leaders): array
    {
        $red = array_values(array_filter([
            $this->count(count($leaders['no_login']), 'leader has no login', 'leaders have no login'),
            $this->count($leaders['broken_roles'], 'role needs fixing', 'roles need fixing'),
        ]));
        $amber = array_values(array_filter([
            $this->count(count($leaders['never_logged_in']), 'leader has never signed in', 'leaders have never signed in'),
            $this->count(count($leaders['no_app']), 'leader has no app', 'leaders have no app'),
        ]));

        return $this->light($red, $amber);
    }

    /**
     * Roles that need fixing (LeaderRole::scopeNeedsFixing: group deleted, or
     * no group on a role that needs one), counted per church.
     *
     * @return array<int, int> church id => count
     */
    private function brokenRoleCounts(): array
    {
        return $this->cache['broken'] ??= (function () {
            $counts = [];
            foreach ($this->roles() as $r) {
                if ($r->group_id !== null && $this->liveGroup($r->group_id)) {
                    continue; // fine
                }
                if ($r->group_id === null && $r->church_wide) {
                    continue; // church-wide roles carry no group on purpose
                }

                $churches = $r->group_id !== null
                    ? array_filter([$this->churchOfDeleted((int) $r->group_id)])
                    : $this->churchesOfLeader((int) $r->leader_id);

                foreach (array_unique($churches) as $churchId) {
                    $counts[$churchId] = ($counts[$churchId] ?? 0) + 1;
                }
            }

            return $counts;
        })();
    }

    /** The church a deleted group sat in: up through deleted parents to a live group. */
    private function churchOfDeleted(int $groupId): ?int
    {
        $node = $this->allGroups()->get($groupId);
        for ($guard = 0; $node && $guard < 50; $guard++) {
            if ($node->deleted_at === null) {
                return $this->churchOf((int) $node->id);
            }
            $node = $node->parent_id ? $this->allGroups()->get($node->parent_id) : null;
        }

        return null;
    }

    /** Churches a leader belongs to, for a broken role with no group at all. */
    private function churchesOfLeader(int $leaderId): array
    {
        $groups = [];
        foreach ($this->liveGroups() as $g) {
            if ((int) $g->leader_id === $leaderId) {
                $groups[] = $g->id;
            }
        }
        foreach ($this->roles() as $r) {
            if ((int) $r->leader_id === $leaderId && $r->group_id && $this->liveGroup($r->group_id)) {
                $groups[] = $r->group_id;
            }
        }
        $leader = $this->liveLeader($leaderId);
        if ($leader && $leader->member_id) {
            foreach ($this->memberships() as $m) {
                if ((int) $m->id === (int) $leader->member_id) {
                    $groups[] = $m->group_id;
                }
            }
        }

        return array_values(array_unique(array_filter(array_map(fn ($id) => $this->churchOf((int) $id), $groups))));
    }

    // ─── Attendance ─────────────────────────────────────────────────────────

    private function attendanceLight(int $churchId): array
    {
        $current = $this->weekStarts(1)[0];
        $rates = $this->weekRates($churchId, $current, self::DOT_WEEKS);
        $expected = count(array_filter($this->bacentaIds($churchId), fn ($id) => $this->existedBy($id, $current)));

        if ($expected === 0) {
            return ['state' => self::GREEN, ...$rates, 'reasons' => ['No Bacentas yet']];
        }

        $sunday = count(array_filter($this->bacentaIds($churchId),
            fn ($id) => $this->existedBy($id, $current) && $this->sent($id, $current, 'sunday')));
        $reasons = ["{$sunday} of {$expected} Bacentas sent Sunday attendance"];

        if ($rates['midweek_pct'] !== null) {
            $midweek = count(array_filter($this->bacentaIds($churchId),
                fn ($id) => $this->existedBy($id, $current) && $this->sent($id, $current, 'midweek')));
            $reasons[] = "{$midweek} of {$expected} sent midweek attendance";
        }

        // "Sent this week" covers both services, so the weaker one decides.
        $pct = min(array_filter([$rates['sunday_pct'], $rates['midweek_pct']], fn ($v) => $v !== null));

        $state = match (true) {
            $pct < self::RED_BELOW => self::RED,
            $pct < self::GREEN_FROM => self::AMBER,
            default => self::GREEN,
        };

        return ['state' => $state, ...$rates, 'reasons' => $reasons];
    }

    /**
     * How many Bacentas were expected to send in a week and how many did.
     * midweek is null when the church has no midweek service.
     *
     * @return array{expected: int, sunday: int, midweek: ?int}
     */
    private function weekCounts(int $churchId, string $weekStart): array
    {
        $expected = array_filter($this->bacentaIds($churchId), fn ($id) => $this->existedBy($id, $weekStart));
        $did = fn (string $service) => count(array_filter($expected, fn ($id) => $this->sent($id, $weekStart, $service)));

        return [
            'expected' => count($expected),
            'sunday' => $did('sunday'),
            'midweek' => $this->hasMidweekService($churchId) ? $did('midweek') : null,
        ];
    }

    /**
     * group id => when its latest Oversight reminder went (ISO 8601), for
     * reminders dated on or after $weekStart. One query.
     *
     * @return array<int, string>
     */
    private function remindersSince(string $weekStart): array
    {
        return DB::table('attendance_notifications')
            ->where('notification_type', OversightActions::REMINDER_TYPE)
            ->where('date', '>=', $weekStart)
            ->groupBy('parent_group_id')
            ->selectRaw('parent_group_id, MAX(sent_at) AS last_sent')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->parent_group_id => $this->iso($r->last_sent)])
            ->filter()
            ->all();
    }

    /** @return array{sunday_pct: ?int, midweek_pct: ?int} */
    private function weekRates(int $churchId, string $weekStart, int $weeksLoaded): array
    {
        $this->loadSummaries(max($weeksLoaded, self::DOT_WEEKS));

        $expected = array_filter($this->bacentaIds($churchId), fn ($id) => $this->existedBy($id, $weekStart));
        $n = count($expected);
        if ($n === 0) {
            return ['sunday_pct' => null, 'midweek_pct' => null];
        }

        $pct = fn (string $service) => (int) round(100 * count(array_filter($expected,
            fn ($id) => $this->sent($id, $weekStart, $service))) / $n);

        return [
            'sunday_pct' => $pct('sunday'),
            'midweek_pct' => $this->hasMidweekService($churchId) ? $pct('midweek') : null,
        ];
    }

    /** The church has a midweek service if any of its streams has a non-Sunday schedule. */
    private function hasMidweekService(int $churchId): bool
    {
        return $this->schedulesIn($churchId)->contains(fn ($s) => (int) $s->day_of_week !== Carbon::SUNDAY);
    }

    private function sent(int $groupId, string $weekStart, string $service): bool
    {
        $this->loadSummaries(self::DOT_WEEKS);

        return isset($this->cache['sent'][$groupId][$weekStart][$service]);
    }

    /** Whether a Bacenta existed by the end (Sunday) of the given week. */
    private function existedBy(int $groupId, string $weekStart): bool
    {
        $created = $this->group($groupId)->created_at;
        $sunday = Carbon::parse($weekStart)->addDays(6)->toDateString();

        return $created === null || substr((string) $created, 0, 10) <= $sunday;
    }

    /**
     * Report week Mondays, oldest first, 'Y-m-d'. The last is the week holding
     * the most recent Sunday on or before today, in the church's timezone.
     *
     * @return list<string>
     */
    private function weekStarts(int $weeks): array
    {
        $today = Carbon::now($this->timezone())->startOfDay();
        $sunday = $today->isSunday() ? $today : $today->copy()->previous(Carbon::SUNDAY);
        $latest = $sunday->copy()->subDays(6);

        $starts = [];
        for ($i = $weeks - 1; $i >= 0; $i--) {
            $starts[] = $latest->copy()->subWeeks($i)->toDateString();
        }

        return $starts;
    }

    /** One query for every Bacenta's summaries over the weeks needed. */
    private function loadSummaries(int $weeks): void
    {
        if (($this->cache['summaryWeeks'] ?? 0) >= $weeks) {
            return;
        }

        $starts = $this->weekStarts($weeks);
        $from = $starts[0];
        $to = Carbon::parse(end($starts))->addDays(6)->toDateString();

        $sent = [];
        DB::table('attendance_summaries')
            ->whereNull('deleted_at')
            ->whereIn('group_id', $this->allBacentaIds())
            ->whereBetween('date', [$from, $to.' 23:59:59'])
            ->select(['group_id', 'date'])
            ->orderBy('id')
            ->each(function ($row) use (&$sent) {
                $date = Carbon::parse(substr((string) $row->date, 0, 10));
                $week = $date->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
                $sent[(int) $row->group_id][$week][$date->isSunday() ? 'sunday' : 'midweek'] = true;
            }, 1000);

        $this->cache['sent'] = $sent;
        $this->cache['summaryWeeks'] = $weeks;
    }

    // ─── The tree ───────────────────────────────────────────────────────────

    private function assertChurch(int $groupId): int
    {
        if (! $this->isChurch($groupId)) {
            throw (new ModelNotFoundException)->setModel(Group::class, [$groupId]);
        }

        return $groupId;
    }

    /** Every group including deleted ones, id => row. One query. */
    private function allGroups(): Collection
    {
        return $this->cache['allGroups'] ??= DB::table('groups')
            ->select(['id', 'name', 'parent_id', 'group_type_id', 'leader_id', 'is_active', 'created_at', 'deleted_at'])
            ->get()
            ->each(function ($g) {
                $g->id = (int) $g->id;
                $g->parent_id = $g->parent_id === null ? null : (int) $g->parent_id;
                $g->group_type_id = (int) $g->group_type_id;
                $g->leader_id = $g->leader_id === null ? null : (int) $g->leader_id;
                $g->is_active = (bool) $g->is_active;
            })
            ->keyBy('id');
    }

    private function liveGroups(): Collection
    {
        return $this->cache['liveGroups'] ??= $this->allGroups()->whereNull('deleted_at');
    }

    private function liveGroup(int $id): ?object
    {
        return $this->liveGroups()->get($id);
    }

    private function group(int $id): object
    {
        return $this->liveGroups()->get($id);
    }

    /** @return array<int, list<int>> live parent id => live child ids */
    private function childrenMap(): array
    {
        return $this->cache['children'] ??= $this->liveGroups()
            ->filter(fn ($g) => $g->parent_id !== null)
            ->groupBy('parent_id')
            ->map(fn ($kids) => $kids->pluck('id')->all())
            ->all();
    }

    private function activeChildren(int $id): bool
    {
        foreach ($this->childrenMap()[$id] ?? [] as $child) {
            if ($this->group($child)->is_active) {
                return true;
            }
        }

        return false;
    }

    private function countryTypeIds(): array
    {
        return $this->cache['countryTypes'] ??= DB::table('group_types')
            ->where('slug', 'country')->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    private function allBacentaIds(): array
    {
        return $this->cache['allBacentas'] ??= (function () {
            $types = GroupType::bacentaTypeIds();

            return $this->liveGroups()
                ->filter(fn ($g) => $g->is_active && in_array($g->group_type_id, $types, true))
                ->keys()->map(fn ($v) => (int) $v)->all();
        })();
    }

    /** @return list<int> */
    private function churchIds(): array
    {
        return $this->cache['churches'] ??= (function () {
            $countries = $this->countryTypeIds();
            $inScope = $this->scope === null ? null : array_flip($this->scope);
            $ids = [];
            foreach ($this->liveGroups() as $g) {
                if (! $g->is_active || in_array($g->group_type_id, $countries, true)) {
                    continue;
                }
                if ($inScope !== null && ! isset($inScope[$g->id])) {
                    continue;
                }
                $parent = $g->parent_id ? $this->liveGroup($g->parent_id) : null;
                $underCountry = $parent && in_array($parent->group_type_id, $countries, true);
                if ($underCountry || $g->parent_id === null) {
                    $ids[] = (int) $g->id;
                }
            }

            return $ids;
        })();
    }

    /** The church a live group sits in (itself if it is one), or null. */
    private function churchOf(int $groupId): ?int
    {
        $map = $this->cache['churchOf'] ??= (function () {
            $churches = array_flip($this->churchIds());
            $map = [];
            foreach ($this->liveGroups() as $g) {
                $node = $g;
                $found = null;
                for ($guard = 0; $node && $guard < 50; $guard++) {
                    if (isset($churches[$node->id])) {
                        $found = (int) $node->id;
                        break;
                    }
                    $node = $node->parent_id ? $this->liveGroup($node->parent_id) : null;
                }
                $map[$g->id] = $found;
            }

            return $map;
        })();

        return $map[$groupId] ?? null;
    }

    /** @return list<int> the church and every live group under it */
    private function subtree(int $churchId): array
    {
        $this->churchOf($churchId);
        $byChurch = $this->cache['byChurch'] ??= collect($this->cache['churchOf'])
            ->filter()->map(fn ($c, $g) => (int) $g)->groupBy(fn ($g) => $this->cache['churchOf'][$g])
            ->map(fn ($ids) => $ids->values()->all())->all();

        return $byChurch[$churchId] ?? [$churchId];
    }

    /** @return list<int> active Bacentas in the church, by name */
    private function bacentaIds(int $churchId): array
    {
        $all = array_flip($this->allBacentaIds());
        $ids = array_values(array_filter($this->subtree($churchId), fn ($id) => isset($all[$id])));
        usort($ids, fn ($a, $b) => strnatcasecmp($this->group($a)->name, $this->group($b)->name));

        return $ids;
    }

    /** @return list<int> live groups above, nearest first */
    private function ancestorIds(int $groupId): array
    {
        $ids = [];
        $node = $this->liveGroup($groupId);
        for ($guard = 0; $node && $node->parent_id && $guard < 50; $guard++) {
            $node = $this->liveGroup($node->parent_id);
            if ($node) {
                $ids[] = (int) $node->id;
            }
        }

        return $ids;
    }

    private function network(int $churchId): object
    {
        $ancestors = $this->ancestorIds($churchId);

        return $this->group($ancestors ? end($ancestors) : $churchId);
    }

    /** @param list<int> $ids */
    private function groupList(array $ids): array
    {
        $rows = array_map(fn ($id) => ['group_id' => (int) $id, 'name' => $this->group($id)->name], $ids);
        usort($rows, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

        return $rows;
    }

    // ─── People ─────────────────────────────────────────────────────────────

    /** Live leaders with their member's name, id => row. One query. */
    private function leaders(): Collection
    {
        return $this->cache['leaders'] ??= DB::table('leaders')
            ->leftJoin('members', 'members.id', '=', 'leaders.member_id')
            ->whereNull('leaders.deleted_at')
            ->select(['leaders.id', 'leaders.member_id', 'leaders.username', 'leaders.is_active',
                'leaders.last_login_at', 'leaders.login_link_sent_at', 'members.first_name', 'members.last_name'])
            ->get()
            ->each(function ($l) {
                $l->id = (int) $l->id;
                $l->is_active = (bool) $l->is_active;
            })
            ->keyBy('id');
    }

    private function liveLeader(?int $id): ?object
    {
        return $id ? $this->leaders()->get($id) : null;
    }

    private function leaderName(object $leader): string
    {
        return trim(($leader->first_name ?? '').' '.($leader->last_name ?? '')) ?: (string) $leader->username;
    }

    private function person(?object $leader): ?array
    {
        return $leader ? ['leader_id' => (int) $leader->id, 'name' => $this->leaderName($leader)] : null;
    }

    /** Roles that are not deleted, with what the role type is. One query. */
    private function roles(): Collection
    {
        return $this->cache['roles'] ??= DB::table('leader_roles')
            ->leftJoin('role_definitions', fn ($j) => $j->on('role_definitions.id', '=', 'leader_roles.role_definition_id')
                ->whereNull('role_definitions.deleted_at'))
            ->whereNull('leader_roles.deleted_at')
            ->select(['leader_roles.id', 'leader_roles.leader_id', 'leader_roles.group_id', 'leader_roles.is_active',
                'role_definitions.slug', 'role_definitions.permission_level', 'role_definitions.name as role_name'])
            ->get()
            ->each(function ($r) {
                $r->id = (int) $r->id;
                $r->leader_id = (int) $r->leader_id;
                $r->group_id = $r->group_id === null ? null : (int) $r->group_id;
                $r->is_active = (bool) $r->is_active;
                $r->permission_level = (int) $r->permission_level;
                // RoleDefinition::isChurchWide(), on the raw row.
                $r->church_wide = $r->slug !== null && ($r->permission_level >= RoleDefinition::TOP_LEVEL
                    || in_array($r->slug, RoleDefinition::GROUPLESS_SLUGS, true));
            });
    }

    /** @return list<object> */
    private function rolesOn(int $groupId): array
    {
        $byGroup = $this->cache['rolesByGroup'] ??= $this->roles()->whereNotNull('group_id')->groupBy('group_id')->all();

        return isset($byGroup[$groupId]) ? $byGroup[$groupId]->all() : [];
    }

    /** Who leads a group: its own leader, else an active role holder on it. */
    private function leaderOfGroup(int $groupId): ?object
    {
        if ($leader = $this->liveLeader($this->group($groupId)->leader_id)) {
            return $leader;
        }

        foreach ($this->rolesOn($groupId) as $r) {
            if ($r->is_active && ($leader = $this->liveLeader($r->leader_id))) {
                return $leader;
            }
        }

        return null;
    }

    /**
     * When a leader last signed in: last_login_at, or failing that the newest
     * app token they hold (its last_used_at, else created_at). Leaders who
     * signed in before last_login_at existed only have a token, and must not
     * show as "never signed in". Null = neither.
     */
    private function lastSignedInAt(object $leader): ?Carbon
    {
        $login = $leader->last_login_at ? Carbon::parse($leader->last_login_at) : null;
        $token = $this->tokenTimes()[(int) $leader->id] ?? null;

        return ($login && $token) ? ($login->gt($token) ? $login : $token) : ($login ?? $token);
    }

    /** @return array<int, Carbon> leader id => newest app token use (or creation) */
    private function tokenTimes(): array
    {
        return $this->cache['tokens'] ??= Leader::newestTokenTimes();
    }

    /** @return array<int, true> leader ids with an active push token */
    private function pushHolders(): array
    {
        return $this->cache['push'] ??= DB::table('push_tokens')
            ->where('is_active', true)->whereNotNull('leader_id')
            ->distinct()->pluck('leader_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])->all();
    }

    /** Current memberships of live members. One query. */
    private function memberships(): Collection
    {
        return $this->cache['memberships'] ??= DB::table('group_member')
            ->join('members', 'members.id', '=', 'group_member.member_id')
            ->whereNull('members.deleted_at')
            ->whereNull('group_member.left_at')
            ->select(['group_member.group_id', 'members.id', 'members.first_name', 'members.last_name',
                'members.email', 'members.phone_number', 'members.is_active'])
            ->get()
            ->each(function ($m) {
                $m->group_id = (int) $m->group_id;
                $m->id = (int) $m->id;
                $m->is_active = (bool) $m->is_active;
            });
    }

    /** @return list<object> */
    private function membersOf(int $groupId): array
    {
        $byGroup = $this->cache['membersByGroup'] ??= $this->memberships()->groupBy('group_id')->all();

        return isset($byGroup[$groupId]) ? $byGroup[$groupId]->all() : [];
    }

    /** Active attendance schedules on streams in this church. */
    private function schedulesIn(int $churchId): Collection
    {
        $all = $this->cache['schedules'] ??= DB::table('attendance_schedules')
            ->whereNull('deleted_at')->where('is_active', true)
            ->select(['stream_group_id', 'day_of_week'])->get();

        $tree = array_flip($this->subtree($churchId));

        return $all->filter(fn ($s) => isset($tree[(int) $s->stream_group_id]));
    }

    // ─── Small helpers ──────────────────────────────────────────────────────

    private function light(array $red, array $amber): array
    {
        $state = $red ? self::RED : ($amber ? self::AMBER : self::GREEN);

        return ['state' => $state, 'reasons' => [...$red, ...$amber]];
    }

    private function count(int $n, string $one, string $many): ?string
    {
        return match (true) {
            $n === 0 => null,
            $n === 1 => "1 {$one}",
            default => "{$n} {$many}",
        };
    }

    /** A stored (app timezone) time as ISO 8601, or null. */
    private function iso(mixed $value): ?string
    {
        return $value === null ? null : Carbon::parse($value, config('app.timezone'))->toIso8601String();
    }

    private function timezone(): string
    {
        return tenant()?->getTimezone() ?? config('church.timezone', 'Europe/London');
    }
}
