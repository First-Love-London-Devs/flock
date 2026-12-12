<?php

namespace Tests\Feature\Api;

use App\Models\AttendanceSummary;
use App\Models\Group;
use App\Models\Leader;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\BuildsGovernanceFixtures;
use Tests\TestCase;

/**
 * Sending a register for a Bacenta that isn't your own (Boss, 12 Dec 2026).
 *
 * A governor, or anyone over a Bacenta, may send its register when nobody has
 * sent one yet or its own leader has no login. They may not change or delete
 * a register the Bacenta's own leader sent. The register records who sent it.
 */
class SendingForAnotherGroupTest extends TestCase
{
    use BuildsGovernanceFixtures;

    private Group $constituency;
    private Leader $governor;
    private Leader $leader;
    private Group $bacenta;
    private int $memberId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class]);
        $this->seedGovernanceTypes();

        $this->constituency = $this->makeConstituency();
        $this->governor = $this->makeGovernor($this->constituency);
        $this->leader = Leader::factory()->create();
        $this->bacenta = $this->makeCellGroup($this->constituency, $this->leader, 'Romans 3');
        $this->memberId = $this->makeMember($this->bacenta)->id;
    }

    private function register(bool $came = true): array
    {
        return [
            'group_id' => $this->bacenta->id,
            'date' => '2026-12-09',
            'attendances' => [['member_id' => $this->memberId, 'attended' => $came]],
        ];
    }

    private function send(Leader $as): AttendanceSummary
    {
        $id = $this->actingAs($as, 'sanctum')
            ->postJson('/api/v1/attendance/submit', $this->register())
            ->assertCreated()
            ->json('data.id');

        return AttendanceSummary::findOrFail($id);
    }

    private function change(Leader $as, AttendanceSummary $summary)
    {
        return $this->actingAs($as, 'sanctum')->putJson("/api/v1/attendance/{$summary->id}", [
            'attendances' => [['member_id' => $this->memberId, 'attended' => false]],
        ]);
    }

    public function test_a_governor_can_send_when_the_leader_has_not_and_it_records_who_sent_it(): void
    {
        $summary = $this->send($this->governor);

        $this->assertSame($this->governor->id, $summary->submitted_by_leader_id);

        $name = $this->governor->member->first_name.' '.$this->governor->member->last_name;
        $this->actingAs($this->leader, 'sanctum')->getJson("/api/v1/attendance/{$summary->id}")
            ->assertOk()
            ->assertJsonPath('data.sent_by', $name)
            ->assertJsonPath('data.can_change', true);
    }

    public function test_the_leader_can_correct_a_register_the_governor_sent_for_them(): void
    {
        $summary = $this->send($this->governor);

        $this->change($this->leader, $summary)->assertOk();
        $this->assertSame(0, $summary->fresh()->total_attendance);
        $this->assertSame($this->governor->id, $summary->fresh()->submitted_by_leader_id);
    }

    public function test_a_governor_cannot_change_or_delete_a_register_the_leader_sent(): void
    {
        $summary = $this->send($this->leader);

        $this->change($this->governor, $summary)
            ->assertForbidden()
            ->assertJsonPath('success', false);
        $this->assertSame(1, $summary->fresh()->total_attendance);

        $this->actingAs($this->governor, 'sanctum')->deleteJson("/api/v1/attendance/{$summary->id}")->assertForbidden();
        $this->assertNotNull($summary->fresh());

        $this->actingAs($this->governor, 'sanctum')->getJson("/api/v1/attendance/{$summary->id}")
            ->assertOk()
            ->assertJsonPath('data.can_change', false);
    }

    public function test_a_governor_still_cannot_send_a_second_register_over_the_leaders(): void
    {
        $this->send($this->leader);

        $this->actingAs($this->governor, 'sanctum')
            ->postJson('/api/v1/attendance/submit', $this->register())
            ->assertStatus(409);
    }

    public function test_the_leader_can_change_their_own_register(): void
    {
        $summary = $this->send($this->leader);

        $this->change($this->leader, $summary)->assertOk();
    }

    public function test_a_governor_can_change_it_once_the_leader_can_no_longer_sign_in(): void
    {
        $summary = $this->send($this->leader);
        $this->leader->update(['is_active' => false]);

        $this->change($this->governor, $summary)->assertOk();
    }

    public function test_a_governor_can_change_registers_for_a_bacenta_with_no_leader(): void
    {
        $summary = $this->send($this->governor);
        $this->bacenta->update(['leader_id' => null]);

        $this->change($this->makeGovernor($this->constituency), $summary)->assertOk();
    }

    public function test_someone_outside_the_bacenta_still_cannot_touch_it(): void
    {
        $summary = $this->send($this->leader);
        $stranger = $this->makeGovernor($this->makeConstituency('South'));

        $this->change($stranger, $summary)->assertForbidden();
        $this->actingAs($stranger, 'sanctum')->postJson('/api/v1/attendance/submit', array_merge($this->register(), ['date' => '2026-12-10']))
            ->assertForbidden();
    }
}
