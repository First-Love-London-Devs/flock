<?php

namespace Tests\Feature\Api;

use App\Models\Group;
use App\Models\LeaderRole;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\BuildsGovernanceFixtures;
use Tests\TestCase;

/**
 * The app keeps the leader it was given at sign-in. Without a way to ask again,
 * a group renamed, moved or deleted afterwards stayed on the phone as it was,
 * and screens opened groups that had changed under them.
 */
class AuthMeTest extends TestCase
{
    use BuildsGovernanceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class]);
        $this->seedGovernanceTypes();
    }

    public function test_it_returns_the_leader_as_sign_in_does_with_current_group_names(): void
    {
        $constituency = $this->makeConstituency('If You Love The Lord');
        $governor = $this->makeGovernor($constituency);
        $constituency->update(['name' => 'Romans']);

        $res = $this->actingAs($governor, 'sanctum')->getJson('/api/v1/auth/me')->assertOk();

        $res->assertJsonPath('success', true)
            ->assertJsonPath('leader.id', $governor->id)
            ->assertJsonPath('leader.member.id', $governor->member_id)
            ->assertJsonPath('leader.leader_roles.0.group.name', 'Romans')
            ->assertJsonPath('leader.leader_roles.0.role_definition.slug', 'governor');
        $this->assertArrayHasKey('group_type', $res->json('leader.leader_roles.0.group'));
        $this->assertArrayNotHasKey('password', $res->json('leader'));
    }

    public function test_roles_added_after_sign_in_show_up(): void
    {
        $constituency = $this->makeConstituency();
        $governor = $this->makeGovernor($constituency);
        $cell = $this->makeCellGroup($constituency);
        LeaderRole::create([
            'leader_id' => $governor->id,
            'role_definition_id' => $governor->leaderRoles()->first()->role_definition_id,
            'group_id' => $cell->id,
            'is_active' => true,
        ]);

        $groups = collect($this->actingAs($governor, 'sanctum')->getJson('/api/v1/auth/me')->assertOk()
            ->json('leader.leader_roles'))->pluck('group.id');

        $this->assertTrue($groups->contains($cell->id));
    }

    public function test_a_deleted_group_comes_back_empty_rather_than_stale(): void
    {
        $constituency = $this->makeConstituency();
        $governor = $this->makeGovernor($constituency);
        Group::find($constituency->id)->delete();

        $this->actingAs($governor, 'sanctum')->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('leader.leader_roles.0.group', null);
    }

    public function test_signed_out_callers_are_refused(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
