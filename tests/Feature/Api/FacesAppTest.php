<?php

namespace Tests\Feature\Api;

use App\Models\Member;
use App\Models\NonMember;
use App\Services\AttendanceService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\BuildsGovernanceFixtures;
use Tests\TestCase;

class FacesAppTest extends TestCase
{
    use BuildsGovernanceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class]);
        $this->seedGovernanceTypes();
        Storage::fake('public');
    }

    private function photo(string $name = 'me.jpg'): UploadedFile
    {
        // A real 1x1 PNG, so this needs no GD extension.
        return UploadedFile::fake()->createWithContent($name, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        ));
    }

    public function test_a_leader_can_add_see_replace_and_remove_a_members_photo(): void
    {
        $constituency = $this->makeConstituency();
        $governor = $this->makeGovernor($constituency);
        $member = $this->makeMember($this->makeCellGroup($constituency));
        $this->actingAs($governor, 'sanctum');

        $this->postJson("/api/v1/members/{$member->id}/photo", ['photo' => $this->photo('a.png')])->assertOk();
        $first = $member->fresh()->picture;
        $this->assertStringStartsWith('member-photos/', $first);
        Storage::disk('public')->assertExists($first);

        $this->get("/api/v1/members/{$member->id}/photo")->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->postJson("/api/v1/members/{$member->id}/photo", ['photo' => $this->photo('b.png')])->assertOk();
        Storage::disk('public')->assertMissing($first);

        $this->deleteJson("/api/v1/members/{$member->id}/photo")->assertOk();
        $this->assertNull($member->fresh()->picture);
        $this->getJson("/api/v1/members/{$member->id}/photo")->assertNotFound();
    }

    public function test_photos_outside_the_leaders_scope_are_refused(): void
    {
        $governor = $this->makeGovernor($this->makeConstituency());
        $other = $this->makeMember($this->makeCellGroup($this->makeConstituency('South')));
        $this->actingAs($governor, 'sanctum');

        $this->getJson("/api/v1/members/{$other->id}/photo")->assertForbidden();
        $this->postJson("/api/v1/members/{$other->id}/photo", ['photo' => $this->photo('a.png')])->assertForbidden();
        $this->deleteJson("/api/v1/members/{$other->id}/photo")->assertForbidden();
    }

    public function test_signed_out_callers_are_refused(): void
    {
        $member = Member::factory()->create();
        $this->getJson("/api/v1/members/{$member->id}/photo")->assertUnauthorized();
    }

    public function test_a_leader_can_set_their_own_photo(): void
    {
        $governor = $this->makeGovernor($this->makeConstituency());

        $this->actingAs($governor, 'sanctum')
            ->postJson("/api/v1/members/{$governor->member_id}/photo", ['photo' => $this->photo('a.png')])
            ->assertOk();
    }

    public function test_only_images_are_accepted_and_only_photo_files_are_served(): void
    {
        $constituency = $this->makeConstituency();
        $governor = $this->makeGovernor($constituency);
        $member = $this->makeMember($this->makeCellGroup($constituency));
        $this->actingAs($governor, 'sanctum');

        $this->postJson("/api/v1/members/{$member->id}/photo", [
            'photo' => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
        ])->assertUnprocessable();

        Storage::disk('public')->put('exports/private.csv', 'x');
        $member->update(['picture' => 'member-photos/../exports/private.csv']);
        $this->getJson("/api/v1/members/{$member->id}/photo")->assertNotFound();
        $this->deleteJson("/api/v1/members/{$member->id}/photo")->assertOk();
        Storage::disk('public')->assertExists('exports/private.csv');
    }

    public function test_a_sent_register_comes_back_with_its_visitors(): void
    {
        $constituency = $this->makeConstituency();
        $governor = $this->makeGovernor($constituency);
        $cell = $this->makeCellGroup($constituency);
        $member = $this->makeMember($cell);
        $visitor = NonMember::create(['first_name' => 'Sara', 'last_name' => 'Brandt', 'group_id' => $cell->id]);

        $summary = app(AttendanceService::class)->submitAttendance(
            $cell->id, now()->toDateString(),
            [['member_id' => $member->id, 'attended' => true]], $governor->id,
            [['non_member_id' => $visitor->id, 'attended' => true, 'is_first_timer' => true]],
        );

        $this->actingAs($governor, 'sanctum')->getJson("/api/v1/attendance/{$summary->id}")
            ->assertOk()
            ->assertJsonPath('data.non_member_attendances.0.non_member_id', $visitor->id)
            ->assertJsonPath('data.non_member_attendances.0.non_member.first_name', 'Sara');
    }

    public function test_overseers_get_a_face_and_number_for_each_leader(): void
    {
        $constituency = $this->makeConstituency();
        $governor = $this->makeGovernor($constituency);
        $leader = $this->makeGovernor($this->makeConstituency('Elsewhere'));
        $leader->member->update(['phone_number' => '07700 900114']);
        $this->makeCellGroup($constituency, $leader);

        $this->actingAs($governor, 'sanctum')->getJson('/api/v1/governor/groups')
            ->assertOk()->assertJsonPath('data.0.leader.phone_number', '07700 900114');

        $bishop = $this->makeBishop();
        $wanted = $this->makeMember($this->makeCellGroup($constituency));
        $wanted->update(['first_name' => 'Zebediah']);
        $this->makeMember($this->makeCellGroup($constituency));

        $this->actingAs($bishop, 'sanctum')->getJson('/api/v1/bishop/members?search=Zebed')
            ->assertOk()->assertJsonPath('data.total', 1);
    }

    public function test_the_bishop_sees_each_governors_attendance_on_a_given_day(): void
    {
        $constituency = $this->makeConstituency();
        $cell = $this->makeCellGroup($constituency);
        $sunday = now()->subWeeks(2)->startOfWeek()->subDay();
        $this->submitAttendance($cell, $sunday, 21);

        $this->actingAs($this->makeBishop(), 'sanctum')
            ->getJson('/api/v1/bishop/governors?date='.$sunday->toDateString())
            ->assertOk()->assertJsonPath('data.0.attendance_on_date', 21);
    }
}
