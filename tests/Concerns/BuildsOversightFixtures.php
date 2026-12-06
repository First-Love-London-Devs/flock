<?php

namespace Tests\Concerns;

use App\Models\AttendanceSchedule;
use App\Models\AttendanceSummary;
use App\Models\Group;
use App\Models\GroupType;
use App\Models\Leader;
use App\Models\LeaderRole;
use App\Models\Member;
use App\Models\PushToken;
use App\Models\RoleDefinition;
use App\Models\User;
use Carbon\Carbon;

/**
 * A small Europe-shaped tenant: Country > Church (gathering service) >
 * Stream > Bacenta, the shape flock:add-country-tier and flock:setup-country
 * build.
 *
 * Groups are created on SETUP_DAY so they exist for every report week; tests
 * then move the clock to TODAY, a Wednesday, whose report week runs Monday
 * 30 Nov to Sunday 6 Dec 2026.
 */
trait BuildsOversightFixtures
{
    protected const SETUP_DAY = '2026-09-01 09:00:00';

    protected const TODAY = '2026-12-09 12:00:00';

    protected const THIS_SUNDAY = '2026-12-06';

    protected const THIS_MIDWEEK = '2026-12-02';

    protected GroupType $countryType;

    protected GroupType $churchType;

    protected GroupType $streamType;

    protected GroupType $bacentaType;

    protected GroupType $sontaType;

    protected RoleDefinition $pastorRole;

    protected RoleDefinition $adminRole;

    protected RoleDefinition $cellLeaderRole;

    protected RoleDefinition $superAdminRole;

    protected function seedOversightTypes(): void
    {
        Carbon::setTestNow(self::SETUP_DAY);

        $type = fn (string $name, string $slug, int $level, bool $tracks) => GroupType::create([
            'name' => $name, 'slug' => $slug, 'level' => $level, 'tracks_attendance' => $tracks, 'is_active' => true,
        ]);
        $this->countryType = $type('Country', 'country', 0, false);
        $this->churchType = $type('Gathering Service', 'gathering-service', 1, false);
        $this->streamType = $type('Stream', 'stream', 2, false);
        $this->bacentaType = $type('Bacenta', 'bacenta', 3, true);
        $this->sontaType = $type('Basonta', 'basonta', 3, true);

        $role = fn (string $name, string $slug, int $level) => RoleDefinition::create([
            'name' => $name, 'slug' => $slug, 'permission_level' => $level, 'is_active' => true,
        ]);
        $this->superAdminRole = $role('Super Admin', 'super-admin', 100);
        $this->pastorRole = $role('Pastor', 'pastor', 80);
        $this->adminRole = $role('Admin', 'admin', 50);
        $this->cellLeaderRole = $role('Cell Leader', 'cell-leader', 40);
    }

    protected function country(string $name): Group
    {
        return $this->makeGroup($name, $this->countryType);
    }

    protected function church(string $name, ?Group $country = null): Group
    {
        return $this->makeGroup($name, $this->churchType, $country);
    }

    protected function stream(string $name, Group $church): Group
    {
        return $this->makeGroup($name, $this->streamType, $church);
    }

    protected function bacenta(string $name, Group $stream, ?Leader $leader = null, int $members = 1): Group
    {
        $bacenta = $this->makeGroup($name, $this->bacentaType, $stream, $leader);
        for ($i = 0; $i < $members; $i++) {
            $this->memberOf($bacenta);
        }

        return $bacenta;
    }

    protected function makeGroup(string $name, GroupType $type, ?Group $parent = null, ?Leader $leader = null): Group
    {
        return Group::create([
            'name' => $name, 'group_type_id' => $type->id, 'parent_id' => $parent?->id,
            'leader_id' => $leader?->id, 'is_active' => true,
        ]);
    }

    protected function memberOf(Group $group, array $attributes = []): Member
    {
        $member = Member::factory()->create($attributes);
        $member->groups()->attach($group->id, ['joined_at' => now(), 'is_primary' => true]);

        return $member;
    }

    /** A leader who has signed in and has the app, unless told otherwise. */
    protected function person(string $first, array $leader = [], bool $app = true, bool $signedIn = true): Leader
    {
        $member = Member::factory()->create(['first_name' => $first, 'last_name' => 'Test']);
        $made = Leader::factory()->create([
            'member_id' => $member->id,
            'username' => strtolower($first).'.'.$member->id,
            'last_login_at' => $signedIn ? now() : null,
            ...$leader,
        ]);

        if ($app) {
            PushToken::create(['leader_id' => $made->id, 'token' => 'ExponentPushToken['.$first.$made->id.']', 'is_active' => true]);
        }

        return $made;
    }

    protected function role(Leader $leader, RoleDefinition $type, ?Group $group): LeaderRole
    {
        return LeaderRole::create(['leader_id' => $leader->id, 'role_definition_id' => $type->id,
            'group_id' => $group?->id, 'is_active' => true, 'assigned_at' => now()]);
    }

    protected function schedule(Group $stream, int $day = 0): AttendanceSchedule
    {
        return AttendanceSchedule::create(['stream_group_id' => $stream->id, 'role_definition_id' => $this->cellLeaderRole->id,
            'day_of_week' => $day, 'start_time' => '09:00', 'end_time' => '12:00', 'is_active' => true]);
    }

    protected function sent(Group $bacenta, string $date, int $count = 10): AttendanceSummary
    {
        return AttendanceSummary::create(['group_id' => $bacenta->id, 'date' => $date, 'total_attendance' => $count]);
    }

    /**
     * A church with nothing wrong: pastor, admin, Sunday and Wednesday times,
     * two led Bacentas that sent both services this week.
     *
     * @return array{church: Group, stream: Group, bacentas: list<Group>, pastor: Leader, admin: Leader}
     */
    protected function healthyChurch(string $name, ?Group $country = null): array
    {
        $church = $this->church($name, $country);
        $pastor = $this->person($name.'Pastor');
        $church->update(['leader_id' => $pastor->id]);
        $admin = $this->person($name.'Admin');
        $this->role($admin, $this->adminRole, $church);

        $stream = $this->stream($name.' Stream', $church);
        $this->schedule($stream, 0);
        $this->schedule($stream, 3);

        $bacentas = [];
        foreach (['A', 'B'] as $letter) {
            $leader = $this->person($name.'Leader'.$letter);
            $bacenta = $this->bacenta("{$name} Bacenta {$letter}", $stream, $leader);
            $this->role($leader, $this->cellLeaderRole, $bacenta);
            $this->sent($bacenta, self::THIS_SUNDAY);
            $this->sent($bacenta, self::THIS_MIDWEEK);
            $bacentas[] = $bacenta;
        }

        return compact('church', 'stream', 'bacentas', 'pastor', 'admin');
    }

    /** A login with the zone-wide Oversight role. */
    protected function oversight(): User
    {
        $user = User::create(['name' => 'Oversight', 'email' => 'oversight@example.test', 'password' => 'password']);
        $user->forceFill(['oversight_role' => User::OVERSIGHT])->save();

        return $user;
    }

    /** An Overseer (bishop) over the churches under $scope. */
    protected function overseerOf(Group $scope): User
    {
        $user = User::create(['name' => 'Bishop', 'email' => 'bishop'.$scope->id.'@example.test', 'password' => 'password']);
        $user->forceFill(['oversight_role' => User::OVERSEER, 'scope_group_id' => $scope->id])->save();

        return $user;
    }

    protected function admin(?Group $scope = null): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin'.($scope?->id ?? '').'@example.test',
            'password' => 'password', 'scope_group_id' => $scope?->id]);
    }

    protected function today(): void
    {
        Carbon::setTestNow(self::TODAY);
    }
}
