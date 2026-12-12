<?php

namespace Tests\Feature\Safeguarding;

use App\Models\Leader;
use App\Models\SafeguardingConcernReport;
use App\Models\Setting;
use App\Services\PushNotificationService;
use App\Support\Safeguarding\ConcernReportAccess;
use App\Support\Safeguarding\ConcernReportForm;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

/**
 * The safeguarding concern report in the Flock app, the same as Poimen's.
 * What has to hold: any leader can send one once the church has a
 * Safeguarding Lead; the answers end up only in a PDF kept encrypted with the
 * app key in the report's database row (no files on disk); only the lead can list, open or delete reports and only the lead
 * is told, with no case details in the push.
 */
class SafeguardingConcernReportTest extends TestCase
{
    private const SECRET = 'Zebra-Quartz-7731 told me about it';

    private $push;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::clearCache();
        $this->withoutMiddleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class]);
        Storage::fake('local');
        Storage::fake('public');

        $this->push = Mockery::mock(PushNotificationService::class);
        $this->app->instance(PushNotificationService::class, $this->push);
    }

    private function makeLead(?Leader $leader = null): Leader
    {
        $leader ??= Leader::factory()->create(['is_active' => true]);
        Setting::set(ConcernReportAccess::LEADS_KEY, [...ConcernReportAccess::leadIds(), $leader->id], 'json');

        return $leader;
    }

    private function answers(array $overrides = []): array
    {
        return array_merge([
            'church_branch' => 'Testville Branch',
            'reported_at' => '9 Dec 2026, 10am',
            'people' => [
                ['full_name' => 'Alex Example', 'role' => 'Person the concern is about (at risk)', 'child_or_adult' => 'Adult', 'connection' => 'Visitor'],
                ['full_name' => '', 'role' => null],
            ],
            'concern_types' => ['Neglect', 'Other'],
            'concern_other' => 'Made-up test case',
            'shared_how' => 'Phone call',
            'contacted' => ['Police', "Children's social services"],
            'what_happened' => "First line.\r\nSecond line.\nThird line. ".self::SECRET,
            'immediate_danger' => 'No',
            'support_needed' => ['None identified'],
            'submitter_name' => 'Sam Sample',
            'confirmed' => true,
        ], $overrides);
    }

    private function storedRaw(): string
    {
        $this->assertSame(1, SafeguardingConcernReport::count());

        return (string) DB::table('safeguarding_concern_reports')->value('encrypted_pdf');
    }

    public function test_a_leader_sends_a_report_and_only_an_encrypted_pdf_in_the_database_keeps_it(): void
    {
        $lead = $this->makeLead();
        $leader = Leader::factory()->create(['is_active' => true]);

        $this->push->shouldReceive('sendToLeader')->once()
            ->withArgs(function ($to, $title, $body, $data) use ($lead) {
                $all = $title.$body.json_encode($data);

                return $to === $lead->id
                    && ! str_contains($all, 'Testville')
                    && ! str_contains($all, 'Alex')
                    && $data['type'] === 'safeguarding_concern_report';
            })->andReturn([]);

        Sanctum::actingAs($leader);
        $response = $this->postJson('/api/v1/safeguarding/reports', $this->answers());

        $response->assertCreated()->assertJson(['success' => true]);
        $this->assertStringNotContainsString('Testville', $response->getContent());

        $raw = $this->storedRaw();
        $this->assertStringNotContainsString('%PDF', $raw, 'stored encrypted');
        $this->assertStringStartsWith('%PDF', Crypt::decryptString($raw), 'encrypted with the app key');
        $this->assertStringStartsWith('%PDF', SafeguardingConcernReport::first()->pdf());
        $this->assertSame([], Storage::disk('local')->allFiles(), 'nothing on disk');
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertArrayNotHasKey('encrypted_pdf', SafeguardingConcernReport::first()->toArray());

        // No answer anywhere in the database.
        $this->assertSame(1, SafeguardingConcernReport::count());
        $tables = array_map(fn ($t) => $t->name, DB::select("SELECT name FROM sqlite_master WHERE type = 'table'"));
        foreach ($tables as $table) {
            foreach (DB::table($table)->get() as $row) {
                $this->assertStringNotContainsString('Zebra-Quartz-7731', json_encode($row), "found in {$table}");
            }
        }
    }

    public function test_nothing_can_be_sent_until_the_church_has_a_lead(): void
    {
        Sanctum::actingAs(Leader::factory()->create(['is_active' => true]));

        $this->getJson('/api/v1/safeguarding/access')->assertJson(['data' => ['can_submit' => false, 'can_review' => false]]);
        $this->postJson('/api/v1/safeguarding/reports', $this->answers())->assertForbidden();
        $this->assertSame(0, SafeguardingConcernReport::count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        // A lead who has been switched off does not count either.
        $this->makeLead(Leader::factory()->create(['is_active' => false]));
        $this->postJson('/api/v1/safeguarding/reports', $this->answers())->assertForbidden();
    }

    public function test_line_breaks_become_real_line_breaks_in_the_pdf(): void
    {
        $sections = ConcernReportForm::sections($this->answers(), 'now');
        $what = collect($sections[4]['rows'])->firstWhere(0, 'What happened?')[1];
        $this->assertSame("First line.\nSecond line.\nThird line. ".self::SECRET, $what);

        $html = view('pdf.safeguarding-concern-report', [
            'sections' => $sections, 'created' => 'now', 'branch' => 'Testville Branch', 'church' => 'Go Church',
        ])->render();
        $this->assertStringContainsString('First line.<br>'."\n".'Second line.<br>', $html);
        $this->assertStringNotContainsString('??', $html);
        $this->assertStringContainsString('Go Church Initial Safeguarding Concern Report', $html);
        $this->assertCount(1, $sections[1]['people']);
        $this->assertStringContainsString('Not provided', $html);
    }

    public function test_html_in_answers_is_escaped(): void
    {
        $html = view('pdf.safeguarding-concern-report', [
            'sections' => ConcernReportForm::sections($this->answers(['what_happened' => '<b>x</b>']), 'now'),
            'created' => 'now', 'branch' => null, 'church' => '<i>Church</i>',
        ])->render();
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<i>Church</i>', $html);
    }

    public function test_guests_are_refused(): void
    {
        $this->makeLead();
        $this->postJson('/api/v1/safeguarding/reports', $this->answers())->assertUnauthorized();
    }

    public function test_validation_errors_do_not_echo_answers(): void
    {
        $this->makeLead();
        Sanctum::actingAs(Leader::factory()->create(['is_active' => true]));
        $response = $this->postJson('/api/v1/safeguarding/reports', $this->answers([
            'church_branch' => '', 'confirmed' => false, 'concern_types' => [],
        ]));
        $response->assertStatus(422)->assertJsonValidationErrors(['church_branch', 'confirmed', 'concern_types']);
        $this->assertStringNotContainsString('Zebra-Quartz', $response->getContent());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_dropdowns_only_take_the_listed_options(): void
    {
        $this->makeLead();
        Sanctum::actingAs(Leader::factory()->create(['is_active' => true]));
        $this->postJson('/api/v1/safeguarding/reports', $this->answers([
            'shared_how' => 'Carrier pigeon',
            'contacted' => ['Police (101)'],
            'people' => [['full_name' => 'A', 'child_or_adult' => 'Teen']],
        ]))->assertStatus(422)->assertJsonValidationErrors(['shared_how', 'contacted.0', 'people.0.child_or_adult']);
    }

    public function test_access_flags_and_emergency_number(): void
    {
        $lead = $this->makeLead();

        Sanctum::actingAs(Leader::factory()->create(['is_active' => true]));
        $this->getJson('/api/v1/safeguarding/access')
            ->assertJson(['data' => ['can_submit' => true, 'can_review' => false, 'emergency_number' => '112']]);

        Setting::set(ConcernReportAccess::EMERGENCY_KEY, '999', 'string');
        Sanctum::actingAs($lead);
        $this->getJson('/api/v1/safeguarding/access')
            ->assertJson(['data' => ['can_submit' => true, 'can_review' => true, 'emergency_number' => '999']]);
    }

    public function test_the_lead_lists_opens_and_deletes_and_nobody_else_can(): void
    {
        $this->push->shouldReceive('sendToLeader')->andReturn([]);
        $lead = $this->makeLead();
        $leader = Leader::factory()->create(['is_active' => true]);

        // Even a super admin by role cannot read them: only the named lead.
        $admin = Leader::factory()->create(['is_active' => true]);
        $role = \App\Models\RoleDefinition::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin', 'permission_level' => 100, 'is_active' => true]);
        \App\Models\LeaderRole::create(['leader_id' => $admin->id, 'role_definition_id' => $role->id, 'group_id' => null, 'is_active' => true]);

        Sanctum::actingAs($leader);
        $this->postJson('/api/v1/safeguarding/reports', $this->answers())->assertCreated();
        $id = SafeguardingConcernReport::first()->id;

        foreach ([$admin, $leader] as $who) {
            Sanctum::actingAs($who);
            $this->getJson('/api/v1/safeguarding/reports')->assertForbidden();
            $this->get("/api/v1/safeguarding/reports/{$id}/pdf")->assertForbidden();
            $this->deleteJson("/api/v1/safeguarding/reports/{$id}")->assertForbidden();
        }

        Sanctum::actingAs($lead);
        $list = $this->getJson('/api/v1/safeguarding/reports')->assertOk();
        $list->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.opened_at', null);
        $this->assertSame(['id', 'received_at', 'opened_at'], array_keys($list->json('data.0')));

        $pdf = $this->get("/api/v1/safeguarding/reports/{$id}/pdf");
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('no-store', $pdf->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertNotNull(SafeguardingConcernReport::find($id)->opened_at);

        $this->deleteJson("/api/v1/safeguarding/reports/{$id}")->assertOk();
        $this->assertSame(0, SafeguardingConcernReport::count());
        $this->assertSame(0, DB::table('safeguarding_concern_reports')->count(), 'the report itself is gone');
        $this->get("/api/v1/safeguarding/reports/{$id}/pdf")->assertNotFound();
    }

    public function test_a_failed_render_logs_no_answers_and_keeps_nothing(): void
    {
        Log::spy();
        $this->makeLead();
        SafeguardingConcernReport::saving(fn () => throw new \RuntimeException('Zebra-Quartz-7731'));
        Sanctum::actingAs(Leader::factory()->create(['is_active' => true]));

        $this->postJson('/api/v1/safeguarding/reports', $this->answers())->assertStatus(500);
        $this->assertSame(0, SafeguardingConcernReport::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        Log::shouldHaveReceived('error')->withArgs(
            fn ($message, $context = []) => ! str_contains($message.json_encode($context), 'Zebra-Quartz')
        )->once();
    }
}
