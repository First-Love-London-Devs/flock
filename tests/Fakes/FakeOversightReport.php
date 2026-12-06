<?php

namespace Tests\Fakes;

use Carbon\Carbon;

/**
 * Stands in for App\Services\Oversight\OversightReport until Mason's class
 * lands, returning exactly the shape in the shared contract. All names and
 * numbers are made up. Pass empty: true for a zone with nothing in it yet.
 */
class FakeOversightReport
{
    public function __construct(private bool $empty = false) {}

    /** Scope passed by the page on the last call, for tests to check. */
    public static mixed $lastScope = 'unset';

    /** Records what the page passed; the fake data is the same either way. */
    public function scopedTo(?iterable $groupIds): static
    {
        static::$lastScope = $groupIds === null ? null : collect($groupIds)->map(fn ($v) => (int) $v)->sort()->values()->all();

        return $this;
    }

    private const NETWORKS = [1 => 'Benelux', 2 => 'Germany & Switzerland', 3 => 'Southern Europe'];

    /** group_id => [name, network, setup, setupWhy, leaders, leadersWhy, att, attWhy, sunday, midweek] */
    private const CHURCHES = [
        101 => ['Hamburg', 2, 'red', ['No admin'], 'red', ['3 with no login', '2 never logged in'], 'red', ['9 of 16 sent'], 56, 44],
        102 => ['Lisbon', 3, 'red', ['No pastor, no schedule'], 'red', ['4 with no login'], 'red', ['0 of 8 sent'], 0, 0],
        103 => ['Rome', 3, 'green', [], 'red', ['2 roles on deleted groups'], 'amber', ['12 of 15 sent'], 80, 73],
        104 => ['Antwerp', 1, 'amber', ['2 Bacentas with no leader', '14 missing phone or email'], 'amber', ['3 not on the app'], 'amber', ['10 of 12 sent'], 83, 75],
        105 => ['Brussels', 1, 'amber', ['1 empty group'], 'green', [], 'green', ['17 of 18 sent'], 94, 89],
        106 => ['Zurich', 2, 'green', [], 'amber', ['2 never logged in'], 'green', ['12 of 13 sent'], 92, 92],
        107 => ['Madrid', 3, 'green', [], 'green', [], 'amber', ['8 of 10 sent'], 80, 90],
        108 => ['Amsterdam', 1, 'green', [], 'green', [], 'green', ['22 of 22 sent'], 100, 95],
        109 => ['Berlin', 2, 'green', [], 'green', [], 'green', ['9 of 9 sent'], 100, 100],
    ];

    /** Today at a set time, as the report sends it (ISO 8601). */
    private static function todayAt(int $h, int $m): string
    {
        return now()->setTime($h, $m)->toIso8601String();
    }

    public function overview(): array
    {
        if ($this->empty) {
            return ['totals' => ['churches' => 0, 'setup' => $z = ['red' => 0, 'amber' => 0, 'green' => 0], 'leaders' => $z, 'attendance' => $z], 'networks' => [], 'churches' => []];
        }

        $rank = ['red' => 0, 'amber' => 1, 'green' => 2];
        $churches = [];
        foreach (self::CHURCHES as $id => [$name, $net, $s, $sw, $l, $lw, $a, $aw, $sun, $mid]) {
            $worst = collect([$s, $l, $a])->sortBy(fn ($x) => $rank[$x])->first();
            $churches[] = [
                'group_id' => $id, 'name' => $name, 'network_id' => $net, 'network' => self::NETWORKS[$net], 'worst' => $worst,
                'setup' => ['state' => $s, 'reasons' => $sw],
                'leaders' => ['state' => $l, 'reasons' => $lw],
                'attendance' => ['state' => $a, 'sunday_pct' => $sun, 'midweek_pct' => $mid, 'reasons' => $aw],
            ];
        }
        usort($churches, fn ($x, $y) => [$rank[$x['worst']], $x['name']] <=> [$rank[$y['worst']], $y['name']]);

        $count = fn (string $k) => [
            'red' => collect($churches)->where("{$k}.state", 'red')->count(),
            'amber' => collect($churches)->where("{$k}.state", 'amber')->count(),
            'green' => collect($churches)->where("{$k}.state", 'green')->count(),
        ];

        return [
            'totals' => ['churches' => count($churches), 'setup' => $count('setup'), 'leaders' => $count('leaders'), 'attendance' => $count('attendance')],
            'networks' => collect(self::NETWORKS)->map(function ($n, $id) use ($churches) {
                $mine = collect($churches)->where('network_id', $id);

                return [
                    'id' => $id, 'name' => $n, 'churches' => $mine->count(),
                    'red' => $mine->where('worst', 'red')->count(),
                    'amber' => $mine->where('worst', 'amber')->count(),
                    'green' => $mine->where('worst', 'green')->count(),
                    'sunday_pct' => (int) round($mine->avg('attendance.sunday_pct')),
                    'midweek_pct' => (int) round($mine->avg('attendance.midweek_pct')),
                ];
            })->sortBy('name')->values()->all(),
            'churches' => $churches,
        ];
    }

    /** The to-fix list, in the shape OversightReport::toFix() returns. */
    public function toFix(): array
    {
        if ($this->empty) {
            return ['churches' => [], 'done' => [], 'not_started' => 0];
        }

        return [
            'churches' => [
                ['group_id' => 101, 'name' => 'Hamburg', 'network' => 'Germany & Switzerland', 'worst' => 'red', 'items' => [
                    ['kind' => 'roles', 'severity' => 'red', 'count' => 2, 'roles' => [
                        ['role_id' => 1, 'leader' => 'Kofi Mensah', 'role' => 'Cell Leader', 'problem' => 'its group Titus 2 was deleted', 'suggest' => 'JE Choir', 'pastoral' => false],
                        ['role_id' => 2, 'leader' => 'Ama Owusu', 'role' => 'Pastor', 'problem' => 'no group picked', 'suggest' => 'Hamburg', 'pastoral' => true],
                    ]],
                    ['kind' => 'no_pastor', 'severity' => 'red', 'count' => 1, 'suggest' => 'Ama Owusu'],
                    ['kind' => 'no_admin', 'severity' => 'red', 'count' => 1],
                    ['kind' => 'no_schedule', 'severity' => 'red', 'count' => 1],
                    ['kind' => 'attendance', 'severity' => 'red', 'count' => 7, 'sent' => 9, 'expected' => 16],
                    ['kind' => 'no_leader', 'severity' => 'amber', 'count' => 2, 'names' => ['Steilshoop', 'Wandsbek']],
                ]],
                ['group_id' => 104, 'name' => 'Antwerp', 'network' => 'Benelux', 'worst' => 'amber', 'items' => [
                    ['kind' => 'no_app', 'severity' => 'amber', 'count' => 3, 'names' => ['Ben', 'Eva', 'Jo']],
                ]],
            ],
            'done' => [['group_id' => 108, 'name' => 'Amsterdam', 'network' => 'Benelux']],
            'not_started' => 27,
        ];
    }

    public function churchSetup(int $groupId): array
    {
        return [
            'pastor' => ['leader_id' => 1, 'name' => 'Ps. Samuel Adjei'],
            'admin' => $groupId === 101 ? null : ['leader_id' => 2, 'name' => 'Ruth Boateng'],
            'schedule_set' => $groupId !== 102,
            'bacenta_count' => 12,
            'bacentas_without_leader' => [['group_id' => 501, 'name' => 'Berchem'], ['group_id' => 502, 'name' => 'Mortsel']],
            'empty_groups' => [['group_id' => 503, 'name' => 'Hoboken']],
            'members_missing_contact' => [
                ['member_id' => 901, 'name' => 'Abena Kyei', 'missing' => ['phone']],
                ['member_id' => 902, 'name' => 'Jonas Peeters', 'missing' => ['email']],
                ['member_id' => 903, 'name' => 'Grace Nyarko', 'missing' => ['phone', 'email']],
                ['member_id' => 904, 'name' => 'Isaac Mensah', 'missing' => ['email']],
            ],
        ];
    }

    public function churchLeaders(int $groupId): array
    {
        return [
            'no_login' => [
                ['leader_id' => 11, 'name' => 'Kwame Asante', 'group' => 'Altona', 'login_link_sent_at' => null],
                // Sent today: shows the time and no button.
                ['leader_id' => 12, 'name' => 'Efua Mensah', 'group' => 'Barmbek', 'login_link_sent_at' => self::todayAt(9, 40)],
                ['leader_id' => 16, 'name' => 'Tobias Weber', 'group' => 'Eimsbüttel', 'login_link_sent_at' => null],
            ],
            'never_logged_in' => [
                // Sent on an earlier day: can be sent again.
                ['leader_id' => 13, 'name' => 'Nana Ampofo', 'group' => 'Harburg', 'login_link_sent_at' => now()->subDays(3)->setTime(18, 5)->toIso8601String()],
            ],
            'no_app' => [['leader_id' => 14, 'name' => 'Akosua Frimpong', 'group' => 'Wandsbek', 'login_link_sent_at' => null]],
            'broken_roles' => 2,
            'groups_without_leader' => [['group_id' => 601, 'name' => 'Steilshoop']],
        ];
    }

    public function attendance(int $weeks = 6): array
    {
        if ($this->empty) {
            return [];
        }

        $start = now()->startOfWeek(Carbon::SUNDAY)->subWeeks($weeks - 1);

        return collect(self::CHURCHES)->map(function ($c, $id) use ($weeks, $start) {
            [$name, $net, , , , , , , $sun, $mid] = $c;
            $rows = [];
            for ($i = 0; $i < $weeks; $i++) {
                $wobble = (($id * 7 + $i * 13) % 11) - 5;
                $last = $i === $weeks - 1;
                $rows[] = [
                    'week_start' => $start->copy()->addWeeks($i)->toDateString(),
                    'sunday_pct' => $last ? $sun : max(0, min(100, $sun + $wobble + 4)),
                    'midweek_pct' => $last ? $mid : max(0, min(100, $mid + $wobble)),
                ];
            }

            return ['group_id' => $id, 'name' => $name, 'network_id' => $net, 'network' => self::NETWORKS[$net], 'weeks' => $rows];
        })->values()->all();
    }

    public function churchAttendance(int $groupId): array
    {
        return [
            'not_sent_this_week' => [
                // Reminded today: shows the time and no button.
                ['group_id' => 701, 'name' => 'Altona', 'leader_id' => 11, 'leader_name' => 'Kwame Asante', 'service' => 'sunday', 'reminded_at' => self::todayAt(9, 12)],
                ['group_id' => 702, 'name' => 'Barmbek', 'leader_id' => 12, 'leader_name' => 'Efua Mensah', 'service' => 'sunday', 'reminded_at' => null],
                ['group_id' => 601, 'name' => 'Steilshoop', 'leader_id' => null, 'leader_name' => null, 'service' => 'sunday', 'reminded_at' => null],
                ['group_id' => 703, 'name' => 'Ottensen', 'leader_id' => 15, 'leader_name' => 'Lukas Schmidt', 'service' => 'sunday', 'reminded_at' => null],
                ['group_id' => 703, 'name' => 'Ottensen', 'leader_id' => 15, 'leader_name' => 'Lukas Schmidt', 'service' => 'midweek', 'reminded_at' => null],
            ],
            'missed_two_plus' => [
                ['group_id' => 701, 'name' => 'Altona', 'leader_id' => 11, 'leader_name' => 'Kwame Asante', 'weeks_missed' => 3, 'dots' => ['sent', 'sent', 'sent', 'missed', 'missed', 'missed']],
                ['group_id' => 702, 'name' => 'Barmbek', 'leader_id' => 12, 'leader_name' => 'Efua Mensah', 'weeks_missed' => 2, 'dots' => ['sent', 'none', 'sent', 'sent', 'missed', 'missed']],
                ['group_id' => 601, 'name' => 'Steilshoop', 'leader_id' => null, 'leader_name' => null, 'weeks_missed' => 4, 'dots' => ['sent', 'sent', 'missed', 'missed', 'missed', 'missed']],
            ],
        ];
    }
}
