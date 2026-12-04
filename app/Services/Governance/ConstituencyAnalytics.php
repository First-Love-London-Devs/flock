<?php

namespace App\Services\Governance;

use App\Models\Attendance;
use App\Models\AttendanceSummary;
use App\Models\Group;
use App\Models\Member;
use App\Models\NonMemberAttendance;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ConstituencyAnalytics
{
    public function dashboard(Group $constituency): array
    {
        $cellGroupIds = $this->cellGroupIdsFor($constituency);

        $totalMembers = Member::whereHas('groups', fn ($q) =>
            $q->whereIn('groups.id', $cellGroupIds)
        )->count();

        // total_leaders = distinct leader_id assignments across the constituency's cell groups
        $totalLeaders = Group::whereIn('id', $cellGroupIds)
            ->whereNotNull('leader_id')
            ->distinct('leader_id')
            ->count('leader_id');

        [$weekStart, $weekEnd] = $this->currentWeekBounds();
        $thisWeekSummaries = AttendanceSummary::whereIn('group_id', $cellGroupIds)
            ->whereBetween('date', [$weekStart, $weekEnd])
            ->get();

        $sundayRows = $thisWeekSummaries->filter(fn ($s) => Carbon::parse($s->date)->isSunday());
        $midweekRows = $thisWeekSummaries->reject(fn ($s) => Carbon::parse($s->date)->isSunday());

        return [
            'total_members' => $totalMembers,
            'total_groups' => count($cellGroupIds),
            'total_leaders' => $totalLeaders,
            'sunday_attendance' => (int) $sundayRows->sum('total_attendance'),
            'midweek_attendance' => (int) $midweekRows->sum('total_attendance'),
            'groups_submitted_sunday' => $sundayRows->pluck('group_id')->unique()->count(),
            'groups_submitted_midweek' => $midweekRows->pluck('group_id')->unique()->count(),
        ];
    }

    public function groups(Group $constituency): array
    {
        [$weekStart, $weekEnd] = $this->currentWeekBounds();

        $cellGroups = Group::where('parent_id', $constituency->id)
            ->where('is_active', true)
            ->with(['leader.member'])
            ->withCount('members')
            ->get();

        $cellGroupIds = $cellGroups->pluck('id')->all();
        $thisWeek = AttendanceSummary::whereIn('group_id', $cellGroupIds)
            ->whereBetween('date', [$weekStart, $weekEnd])
            ->get()
            ->groupBy('group_id');

        return $cellGroups->map(function ($g) use ($thisWeek) {
            $rows = $thisWeek->get($g->id, collect());
            $sundayRow = $rows->first(fn ($r) => Carbon::parse($r->date)->isSunday());
            $midweekRow = $rows->first(fn ($r) => !Carbon::parse($r->date)->isSunday());

            $leaderMember = $g->leader?->member;

            return [
                'id' => $g->id,
                'name' => $g->name,
                'members_count' => $g->members_count,
                'leader_name' => $leaderMember ? trim($leaderMember->first_name . ' ' . $leaderMember->last_name) : null,
                'leader' => $this->contact($leaderMember),
                'sunday_submitted' => (bool) $sundayRow,
                'midweek_submitted' => (bool) $midweekRow,
                'latest_sunday_attendance' => $sundayRow?->total_attendance,
                'latest_midweek_attendance' => $midweekRow?->total_attendance,
            ];
        })->all();
    }

    public function groupDetail(Group $constituency, int $groupId): ?array
    {
        $group = Group::where('id', $groupId)
            ->where('parent_id', $constituency->id)
            ->where('is_active', true)
            ->with(['leader.member', 'members'])
            ->withCount('members')
            ->first();

        if (!$group) {
            return null;
        }

        [$weekStart, $weekEnd] = $this->currentWeekBounds();
        $rows = AttendanceSummary::where('group_id', $group->id)
            ->whereBetween('date', [$weekStart, $weekEnd])
            ->get();

        $sundayRow = $rows->first(fn ($r) => Carbon::parse($r->date)->isSunday());
        $midweekRow = $rows->first(fn ($r) => !Carbon::parse($r->date)->isSunday());
        $leaderMember = $group->leader?->member;

        return [
            'id' => $group->id,
            'name' => $group->name,
            'members_count' => $group->members_count,
            'leader_name' => $leaderMember ? trim($leaderMember->first_name . ' ' . $leaderMember->last_name) : null,
            'leader' => $this->contact($leaderMember),
            'sunday_submitted' => (bool) $sundayRow,
            'midweek_submitted' => (bool) $midweekRow,
            'latest_sunday_attendance' => $sundayRow?->total_attendance,
            'latest_midweek_attendance' => $midweekRow?->total_attendance,
            'members' => $group->members->map(fn ($m) => [
                'id' => $m->id,
                'first_name' => $m->first_name,
                'last_name' => $m->last_name,
                'is_active' => (bool) $m->is_active,
                'picture' => $m->picture,
                'phone_number' => $m->phone_number,
            ])->values()->all(),
        ];
    }

    public function members(Group $constituency, int $perPage = 25, ?string $search = null): LengthAwarePaginator
    {
        $cellGroupIds = $this->cellGroupIdsFor($constituency);

        $query = Member::whereHas('groups', fn ($q) => $q->whereIn('groups.id', $cellGroupIds));
        $this->searchMembers($query, $search);

        return $query->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate($perPage);
    }

    public function attendance(Group $constituency, string $serviceType, ?Carbon $date = null): array
    {
        $date = ($date ?? Carbon::today())->copy()->startOfDay();
        $cellGroups = Group::where('parent_id', $constituency->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $rows = AttendanceSummary::whereIn('group_id', $cellGroups->pluck('id'))
            ->whereDate('date', $date->toDateString())
            ->get()
            ->keyBy('group_id');

        $rowMatchesService = function (AttendanceSummary $r) use ($serviceType): bool {
            $isSunday = Carbon::parse($r->date)->isSunday();
            return $serviceType === 'sunday' ? $isSunday : !$isSunday;
        };

        $matched = $rows->filter($rowMatchesService);

        // Per-summary ministered/rehearsed tallies (ministry groups only set
        // these; non-ministry groups contribute 0). Single grouped query.
        $ministryTallies = Attendance::whereIn('attendance_summary_id', $matched->pluck('id'))
            ->selectRaw('attendance_summary_id, SUM(ministered) as ministered, SUM(rehearsed) as rehearsed')
            ->groupBy('attendance_summary_id')
            ->get()
            ->keyBy('attendance_summary_id');

        $byGroup = $cellGroups->map(function (Group $g) use ($rows, $rowMatchesService, $ministryTallies) {
            $row = $rows->get($g->id);
            $submitted = $row && $rowMatchesService($row);
            $tally = $submitted ? $ministryTallies->get($row->id) : null;

            return [
                'group_id' => $g->id,
                'group_name' => $g->name,
                'attendance' => $submitted ? (int) $row->total_attendance : null,
                'ministered' => $tally ? (int) $tally->ministered : ($submitted ? 0 : null),
                'rehearsed' => $tally ? (int) $tally->rehearsed : ($submitted ? 0 : null),
                'submitted' => $submitted,
                'attendance_summary_id' => $submitted ? (int) $row->id : null,
            ];
        });

        $totalAttendance = (int) $matched->sum('total_attendance');
        $visitorCount = (int) $matched->sum('visitor_count');
        $totalMinistered = (int) $ministryTallies->sum('ministered');
        $totalRehearsed = (int) $ministryTallies->sum('rehearsed');

        return [
            'date' => $date->toDateString(),
            'service_type' => $serviceType,
            'total_attendance' => $totalAttendance,
            'member_count' => max(0, $totalAttendance - $visitorCount),
            'visitor_count' => $visitorCount,
            'total_ministered' => $totalMinistered,
            'total_rehearsed' => $totalRehearsed,
            'groups_submitted' => $matched->count(),
            'total_groups' => $cellGroups->count(),
            'by_group' => $byGroup->values()->all(),
        ];
    }

    public function tenantWideAttendance(CarbonPeriod $range): array
    {
        $cellGroupIds = $this->allConstituencyCellGroupIds();
        return $this->attendanceForCellGroups($cellGroupIds, $range);
    }

    /**
     * Diocese-wide attendance summary for the bishop dashboard: a single flat
     * snapshot of the chosen service (sunday|midweek) aggregated across every
     * cell group under every constituency.
     */
    public function tenantWideSummary(string $serviceType, ?Carbon $date = null): array
    {
        $cellGroupIds = $this->allConstituencyCellGroupIds();

        $matchesService = fn (AttendanceSummary $r): bool =>
            $serviceType === 'sunday'
                ? Carbon::parse($r->date)->isSunday()
                : !Carbon::parse($r->date)->isSunday();

        // Default to the most recent date (on or before today) that actually has a
        // submission for this service, so opening "Sunday" on a Tuesday shows last
        // Sunday's numbers rather than an empty "today".
        if (!$date) {
            $recent = AttendanceSummary::whereIn('group_id', $cellGroupIds)
                ->whereDate('date', '<=', Carbon::today()->toDateString())
                ->orderByDesc('date')
                ->get(['id', 'date'])
                ->first($matchesService)?->date;
            $date = $recent ? Carbon::parse($recent) : Carbon::today();
        }
        $date = $date->copy()->startOfDay();

        $matched = AttendanceSummary::whereIn('group_id', $cellGroupIds)
            ->whereDate('date', $date->toDateString())
            ->get()
            ->filter($matchesService);

        $totalAttendance = (int) $matched->sum('total_attendance');
        $visitorCount = (int) $matched->sum('visitor_count');
        $summaryIds = $matched->pluck('id');

        $newConvertCount = (int) Attendance::whereIn('attendance_summary_id', $summaryIds)
                ->where('is_new_convert', true)->count()
            + (int) NonMemberAttendance::whereIn('attendance_summary_id', $summaryIds)
                ->where('is_new_convert', true)->count();

        $totalMembers = Member::whereHas('groups', fn ($q) =>
            $q->whereIn('groups.id', $cellGroupIds)
        )->count();

        return [
            'date' => $date->toDateString(),
            'service_type' => $serviceType,
            'total_attendance' => $totalAttendance,
            'member_count' => max(0, $totalAttendance - $visitorCount),
            'visitor_count' => $visitorCount,
            'total_members' => $totalMembers,
            'first_timer_count' => (int) $matched->sum('first_timer_count'),
            'new_convert_count' => $newConvertCount,
            'groups_submitted' => $matched->count(),
            'total_groups' => count($cellGroupIds),
        ];
    }

    public function tenantWideMembers(int $perPage = 25, ?string $search = null): LengthAwarePaginator
    {
        $cellGroupIds = $this->allConstituencyCellGroupIds();

        $query = Member::whereHas('groups', fn ($q) => $q->whereIn('groups.id', $cellGroupIds));
        $this->searchMembers($query, $search);

        return $query->orderBy('last_name')->orderBy('first_name')
            ->paginate($perPage);
    }

    /** @param  ?Carbon  $date  Also give each constituency's attendance on this day. */
    public function constituencySummaries(?Carbon $date = null): array
    {
        [$weekStart, $weekEnd] = $this->currentWeekBounds();
        $constituencyTypeIds = $this->constituencyGroupTypeIds();
        if ($constituencyTypeIds->isEmpty()) return [];

        $constituencies = Group::whereIn('group_type_id', $constituencyTypeIds)
            ->where('is_active', true)
            ->get();

        return $constituencies->map(function (Group $c) use ($weekStart, $weekEnd, $date) {
            $cellGroupIds = $this->cellGroupIdsFor($c);

            $totalMembers = Member::whereHas('groups', fn ($q) => $q->whereIn('groups.id', $cellGroupIds))->count();

            $rows = AttendanceSummary::whereIn('group_id', $cellGroupIds)
                ->whereBetween('date', [$weekStart, $weekEnd])
                ->get();

            $sunday = (int) $rows->filter(fn ($r) => Carbon::parse($r->date)->isSunday())->sum('total_attendance');
            $midweek = (int) $rows->reject(fn ($r) => Carbon::parse($r->date)->isSunday())->sum('total_attendance');

            $governorRole = \App\Models\LeaderRole::where('group_id', $c->id)
                ->where('is_active', true)
                ->whereHas('roleDefinition', fn ($q) => $q->where('slug', 'governor'))
                ->with('leader.member')
                ->first();

            $governor = null;
            if ($governorRole && $governorRole->leader) {
                $governor = [
                    'id' => $governorRole->leader->id,
                    'member' => $this->contact($governorRole->leader->member),
                ];
            }

            return [
                'id' => $c->id,
                'constituency_name' => $c->name,
                'total_members' => $totalMembers,
                'total_groups' => count($cellGroupIds),
                'sunday_attendance' => $sunday,
                'midweek_attendance' => $midweek,
                'attendance_on_date' => $date
                    ? (int) AttendanceSummary::whereIn('group_id', $cellGroupIds)->whereDate('date', $date->toDateString())->sum('total_attendance')
                    : null,
                'governor' => $governor,
            ];
        })->all();
    }

    public function attendanceTrend(Group $constituency, int $weeks = 8): array
    {
        $cellGroupIds = $this->cellGroupIdsFor($constituency);
        $since = Carbon::now()->subWeeks($weeks - 1)->startOfWeek();

        $rows = AttendanceSummary::whereIn('group_id', $cellGroupIds)
            ->where('date', '>=', $since->toDateString())
            ->orderBy('date')
            ->get();

        $result = [];
        for ($i = $weeks - 1; $i >= 0; $i--) {
            $weekStart = Carbon::now()->subWeeks($i)->startOfWeek();
            $weekEnd   = $weekStart->copy()->endOfWeek();

            $weekRows = $rows->filter(
                fn ($r) => Carbon::parse($r->date)->between($weekStart, $weekEnd)
            );

            $result[] = [
                'week'    => $weekStart->format('M j'),
                'sunday'  => (int) $weekRows->filter(fn ($r) => Carbon::parse($r->date)->isSunday())->sum('total_attendance'),
                'midweek' => (int) $weekRows->reject(fn ($r) => Carbon::parse($r->date)->isSunday())->sum('total_attendance'),
            ];
        }

        return $result;
    }

    public function attendancePulse(Group $constituency): array
    {
        $cellGroupIds = $this->cellGroupIdsFor($constituency);
        $since = Carbon::now()->subWeeks(5)->startOfWeek();

        $groups = Group::whereIn('id', $cellGroupIds)->withCount('members')->get();

        $allSummaries = AttendanceSummary::whereIn('group_id', $cellGroupIds)
            ->where('date', '>=', $since->toDateString())
            ->get()
            ->groupBy('group_id');

        return $groups->map(function (Group $group) use ($allSummaries) {
            $rows       = $allSummaries->get($group->id, collect());
            $sundayRows = $rows->filter(fn ($r) => Carbon::parse($r->date)->isSunday())->sortBy('date');

            $memberCount = max(1, $group->members_count);
            $avgSunday   = $sundayRows->count() > 0 ? $sundayRows->avg('total_attendance') : 0;
            $rate        = $avgSunday / $memberCount;

            $pulse = match (true) {
                $rate >= 0.75 => 'stable',
                $rate >= 0.50 => 'mild',
                $rate >= 0.25 => 'urgent',
                default       => 'critical',
            };

            return [
                'group_id'        => $group->id,
                'group_name'      => $group->name,
                'members_count'   => $group->members_count,
                'avg_attendance'  => round($avgSunday, 1),
                'attendance_rate' => round($rate * 100),
                'pulse'           => $pulse,
                'recent_weeks'    => $sundayRows->map(fn ($r) => (int) $r->total_attendance)->values()->all(),
            ];
        })->sortBy('attendance_rate')->values()->all();
    }

    public function firstTimers(Group $constituency, int $daysBack = 28): array
    {
        $cellGroupIds = $this->cellGroupIdsFor($constituency);
        $since = Carbon::now()->subDays($daysBack)->toDateString();

        $summaries = AttendanceSummary::whereIn('group_id', $cellGroupIds)
            ->where('date', '>=', $since)
            ->get()
            ->keyBy('id');

        if ($summaries->isEmpty()) {
            return [];
        }

        $groups = Group::whereIn('id', $cellGroupIds)->pluck('name', 'id');

        $nonMemberRows = NonMemberAttendance::whereIn('attendance_summary_id', $summaries->pluck('id')->all())
            ->where(fn ($q) => $q->where('is_first_timer', true)->orWhere('is_new_convert', true))
            ->with('nonMember')
            ->get();

        return $nonMemberRows
            ->map(function ($nma) use ($summaries, $groups) {
                $summary = $summaries->get($nma->attendance_summary_id);
                if (! $summary || ! $nma->nonMember) {
                    return null;
                }
                $nm = $nma->nonMember;

                return [
                    'id'           => $nm->id,
                    'type'         => $nma->is_new_convert ? 'new_convert' : 'first_timer',
                    'name'         => trim($nm->first_name . ' ' . $nm->last_name),
                    'phone_number' => $nm->phone_number,
                    'date'         => $summary->date,
                    'group_name'   => $groups->get($summary->group_id, 'Unknown'),
                ];
            })
            ->filter()
            ->sortByDesc('date')
            ->values()
            ->all();
    }

    private function searchMembers(Builder $query, ?string $search): void
    {
        if ($search === null || trim($search) === '') {
            return;
        }

        $term = '%' . trim($search) . '%';
        $query->where(function ($q) use ($term) {
            $q->where('first_name', 'like', $term)
              ->orWhere('last_name', 'like', $term)
              ->orWhere('phone_number', 'like', $term)
              ->orWhere('email', 'like', $term);
        });
    }

    /** Enough of a leader for their overseer to see a face and call them. */
    private function contact(?Member $member): ?array
    {
        return $member ? $member->only(['id', 'first_name', 'last_name', 'picture', 'phone_number']) : null;
    }

    protected function cellGroupIdsFor(Group $constituency): array
    {
        return Group::where('parent_id', $constituency->id)
            ->where('is_active', true)
            ->pluck('id')
            ->all();
    }

    protected function currentWeekBounds(): array
    {
        // Upper bound is end-of-day datetime so SQLite (which stores Eloquent date casts
        // with a 00:00:00 time) still includes rows on the final day in whereBetween.
        $start = Carbon::now()->startOfWeek();
        return [$start->toDateString(), $start->copy()->endOfWeek()->endOfDay()->toDateTimeString()];
    }

    protected function allConstituencyCellGroupIds(): array
    {
        $constituencyTypeIds = $this->constituencyGroupTypeIds();
        if ($constituencyTypeIds->isEmpty()) return [];

        return Group::whereIn('parent_id', function ($q) use ($constituencyTypeIds) {
            $q->select('id')->from('groups')->whereIn('group_type_id', $constituencyTypeIds);
        })
        ->where('is_active', true)
        ->pluck('id')
        ->all();
    }

    protected function constituencyGroupTypeIds(): \Illuminate\Support\Collection
    {
        return \App\Models\GroupType::whereIn('slug', ['constituency', 'governor'])->pluck('id');
    }

    protected function attendanceForCellGroups(array $cellGroupIds, CarbonPeriod $range): array
    {
        // End-of-day on the upper bound so SQLite (date casts stored with 00:00:00 time)
        // includes rows on the final day in whereBetween.
        $start = Carbon::parse($range->getStartDate())->toDateString();
        $end = Carbon::parse($range->getEndDate())->endOfDay()->toDateTimeString();

        $rows = AttendanceSummary::whereIn('group_id', $cellGroupIds)
            ->whereBetween('date', [$start, $end])
            ->orderBy('date')
            ->get();

        $byDate = $rows->groupBy(fn ($r) => Carbon::parse($r->date)->toDateString());

        $series = $byDate->map(function ($dayRows, $date) {
            $isSunday = Carbon::parse($date)->isSunday();
            $sum = (int) $dayRows->sum('total_attendance');
            return ['date' => $date, 'sunday' => $isSunday ? $sum : null, 'midweek' => $isSunday ? null : $sum];
        })->values()->all();

        $totalSunday = (int) $rows->filter(fn ($r) => Carbon::parse($r->date)->isSunday())->sum('total_attendance');
        $totalMidweek = (int) $rows->reject(fn ($r) => Carbon::parse($r->date)->isSunday())->sum('total_attendance');

        return ['series' => $series, 'totals' => ['sunday' => $totalSunday, 'midweek' => $totalMidweek]];
    }
}
