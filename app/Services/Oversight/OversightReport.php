<?php

namespace App\Services\Oversight;

/**
 * What the Overseer sees: every church in the tenant, with a red / amber /
 * green light for its setup, its leaders and its attendance. Read only.
 *
 * Tenant-wide on purpose. An Overseer looks after the whole zone (on the
 * Europe tenant that is every country, network and church at once), so
 * scope_group_id is ignored here. Callers check Gate 'oversee' first.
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
 *   Attendance: by the share of Bacentas that sent Sunday attendance in the
 *               report week. red < 70%, amber 70-89%, green 90%+. A church
 *               with no Bacentas has nothing to send and shows green with
 *               null percentages.
 *
 * Every state is the string 'red', 'amber' or 'green'.
 */
class OversightReport
{
    public const RED = 'red';

    public const AMBER = 'amber';

    public const GREEN = 'green';

    /**
     * One line per church, worst first, plus the totals for the top cards.
     *
     * @return array{
     *     totals: array{
     *         churches: int,
     *         setup: array{red: int, amber: int, green: int},
     *         leaders: array{red: int, amber: int, green: int},
     *         attendance: array{red: int, amber: int, green: int},
     *     },
     *     networks: list<array{id: int, name: string}>,
     *     churches: list<array{
     *         group_id: int,
     *         name: string,
     *         network_id: int,
     *         network: string,
     *         worst: 'red'|'amber'|'green',
     *         setup: array{state: 'red'|'amber'|'green', reasons: list<string>},
     *         leaders: array{state: 'red'|'amber'|'green', reasons: list<string>},
     *         attendance: array{state: 'red'|'amber'|'green', sunday_pct: ?int, midweek_pct: ?int, reasons: list<string>},
     *     }>,
     * }
     */
    public function overview(): array
    {
        $none = ['red' => 0, 'amber' => 0, 'green' => 0];

        return [
            'totals' => ['churches' => 0, 'setup' => $none, 'leaders' => $none, 'attendance' => $none],
            'networks' => [],
            'churches' => [],
        ];
    }

    /**
     * The Setup tab for one church.
     *
     * pastor: the church group's own leader (groups.leader_id), else the
     * holder of the highest non-admin role on the church group.
     * admin: a holder of the "admin" role on the church or anywhere under it.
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
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException when $groupId is not a church
     */
    public function churchSetup(int $groupId): array
    {
        return [
            'pastor' => null,
            'admin' => null,
            'schedule_set' => false,
            'bacenta_count' => 0,
            'bacentas_without_leader' => [],
            'empty_groups' => [],
            'members_missing_contact' => [],
        ];
    }

    /**
     * The Leaders tab for one church. "Leaders" are everyone who leads a
     * group in the church (groups.leader_id) or holds an active role on one.
     * "group" is the name of a group they lead there.
     *
     * no_login: their app login is switched off (leaders.is_active false).
     * never_logged_in: login on, but they have never signed in.
     * no_app: signed in at some point, but no active push token.
     * broken_roles: roles in this church that need fixing (People > Roles >
     * Needs fixing); deleted groups are traced back to the church they sat in.
     *
     * @return array{
     *     no_login: list<array{leader_id: int, name: string, group: string}>,
     *     never_logged_in: list<array{leader_id: int, name: string, group: string}>,
     *     no_app: list<array{leader_id: int, name: string, group: string}>,
     *     broken_roles: int,
     *     groups_without_leader: list<array{group_id: int, name: string}>,
     * }
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException when $groupId is not a church
     */
    public function churchLeaders(int $groupId): array
    {
        return [
            'no_login' => [],
            'never_logged_in' => [],
            'no_app' => [],
            'broken_roles' => 0,
            'groups_without_leader' => [],
        ];
    }

    /**
     * Every church's submission rate for the last $weeks report weeks, oldest
     * first, ending with the current report week. A percentage is null when
     * the church had no Bacentas to send.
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
        return [];
    }

    /**
     * The Bacentas slide-over for one church.
     *
     * not_sent_this_week: one row per Bacenta per service missing in the
     * report week (a Bacenta that sent neither appears twice).
     * missed_two_plus: Bacentas whose last two or more report weeks in a row
     * have no Sunday attendance. dots: the last six weeks, oldest first;
     * 'none' for a week before the Bacenta existed.
     *
     * @return array{
     *     not_sent_this_week: list<array{group_id: int, name: string, leader_id: ?int, leader_name: ?string, service: 'sunday'|'midweek'}>,
     *     missed_two_plus: list<array{group_id: int, name: string, leader_id: ?int, leader_name: ?string, weeks_missed: int, dots: list<'sent'|'missed'|'none'>}>,
     * }
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException when $groupId is not a church
     */
    public function churchAttendance(int $groupId): array
    {
        return [
            'not_sent_this_week' => [],
            'missed_two_plus' => [],
        ];
    }
}
