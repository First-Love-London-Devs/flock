<?php

namespace Tests\Feature\Safeguarding;

use App\Http\Controllers\Web\SafeguardingConcernWebController;
use App\Models\Leader;
use App\Models\SafeguardingConcernReport;
use App\Models\Setting;
use App\Services\PushNotificationService;
use App\Support\Safeguarding\ConcernReportAccess;
use App\Support\Safeguarding\ConcernReportForm;
use App\Support\Safeguarding\ConcernReportSubmission;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

/**
 * The safeguarding concern report as a public web link. It must end where the
 * app form does (an encrypted PDF only the Safeguarding Lead can open, a push with no
 * details), keep no session or cookies, stay out of search engines, quietly
 * drop bots and cap how often anyone can send.
 */
class SafeguardingConcernWebLinkTest extends TestCase
{
    private const SECRET = 'Walrus-Pebble-4410 fake test words';

    private $push;

    private Leader $leadLeader;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::clearCache();
        $this->withoutMiddleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class]);
        Storage::fake('local');
        Storage::fake('public');
        // The link only exists once the church has a Safeguarding Lead.
        $this->leadLeader = Leader::factory()->create(['is_active' => true]);
        Setting::set(ConcernReportAccess::LEADS_KEY, [$this->leadLeader->id], 'json');
        Setting::set('church_name', 'Go Church', 'string');
        foreach (['sg-web-min|127.0.0.1', 'sg-web-hour|127.0.0.1'] as $k) {
            RateLimiter::clear(md5('safeguarding-web'.$k));
        }
        RateLimiter::clear(SafeguardingConcernWebController::dailyKey());

        $this->push = Mockery::mock(PushNotificationService::class);
        $this->app->instance(PushNotificationService::class, $this->push);
    }

    private function lead(): Leader
    {
        return $this->leadLeader;
    }

    private function token(int $secondsAgo = 60): string
    {
        return Crypt::encryptString((string) (now()->timestamp - $secondsAgo));
    }

    private function answers(array $overrides = []): array
    {
        return array_merge([
            'form_token' => $this->token(),
            'church_branch' => 'Testville Branch',
            'reported_at' => '9 Dec 2026, 10:00',
            'people' => [['full_name' => 'Alex Example', 'role' => 'Witness', 'child_or_adult' => 'Adult', 'connection' => 'Visitor']],
            'concern_types' => ['Neglect'],
            'shared_how' => 'Phone call',
            'what_happened' => "Line one.\nLine two. ".self::SECRET,
            'immediate_danger' => 'No',
            'submitter_name' => 'Sam Sample',
            'confirmed' => true,
        ], $overrides);
    }

    public function test_the_page_opens_without_sign_in_and_stays_private(): void
    {
        $res = $this->get('/safeguarding/report');

        $res->assertOk()
            ->assertSee('Go Church Initial Safeguarding Concern Report')
            ->assertSee('If anyone is in immediate danger, call 112 now.', false)
            ->assertSee('Finish and create report')
            ->assertSee('Person who raised the concern')
            ->assertSee('Not connected to the church')
            ->assertSee('Social media')
            ->assertSee('Adult at risk')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet')
            ->assertHeader('X-Frame-Options', 'DENY');

        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString("default-src 'none'", $res->headers->get('Content-Security-Policy'));
        $this->assertSame([], $res->headers->getCookies(), 'The page must not set any cookie.');
        // No third-party scripts, fonts or trackers.
        $this->assertDoesNotMatchRegularExpression('#(src|href)="https?://#', $res->getContent());
    }

    public function test_a_report_from_the_link_becomes_the_same_encrypted_pdf_and_only_the_lead_is_told(): void
    {
        $lead = $this->lead();
        $this->push->shouldReceive('sendToLeader')->once()->withArgs(function ($to, $title, $body, $data) use ($lead) {
            return $to === $lead->id
                && ! str_contains($title.$body.json_encode($data), 'Walrus')
                && ! str_contains($title.$body.json_encode($data), 'Testville');
        })->andReturn([]);
        Log::spy();

        $res = $this->postJson('/safeguarding/report', $this->answers());

        $res->assertCreated()->assertJson(['success' => true]);
        $this->assertStringNotContainsString('Walrus', $res->getContent());
        $this->assertSame([], $res->headers->getCookies());

        $this->assertSame(1, SafeguardingConcernReport::count());
        $this->assertSame([], Storage::disk('local')->allFiles(), 'nothing on disk');
        $raw = (string) DB::table('safeguarding_concern_reports')->value('encrypted_pdf');
        $this->assertStringNotContainsString('Walrus', $raw);
        $this->assertStringStartsWith('%PDF', Crypt::decryptString($raw));
        $this->assertSame([], Storage::disk('public')->allFiles());

        // No answer anywhere in the database.
        foreach (DB::select('SELECT * FROM safeguarding_concern_reports') as $row) {
            $this->assertStringNotContainsString('Walrus', json_encode($row));
        }
        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('error');
    }

    public function test_the_pdf_says_it_came_through_the_web_link(): void
    {
        $sections = ConcernReportForm::sections($this->answers(), 'now', ConcernReportSubmission::VIA_WEB);
        $rows = array_merge(...array_column($sections, 'rows'));
        $this->assertContains(['Sent through', ConcernReportSubmission::VIA_WEB], $rows);
    }

    public function test_missing_answers_come_back_as_messages_without_echoing_anything(): void
    {
        $this->push->shouldNotReceive('sendToLeader');

        $res = $this->postJson('/safeguarding/report', $this->answers([
            'what_happened' => '',
            'shared_how' => self::SECRET,
            'confirmed' => false,
        ]));

        $res->assertStatus(422)->assertJsonValidationErrors(['what_happened', 'shared_how', 'confirmed']);
        $this->assertStringNotContainsString('Walrus', $res->getContent());
        $this->assertSame(0, SafeguardingConcernReport::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /** @dataProvider botCases */
    public function test_bots_get_a_thank_you_but_nothing_is_saved_or_sent(callable $tweak): void
    {
        $this->lead();
        $this->push->shouldNotReceive('sendToLeader');

        $this->postJson('/safeguarding/report', $tweak($this->answers()))->assertCreated();

        $this->assertSame(0, SafeguardingConcernReport::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public static function botCases(): array
    {
        return [
            'honeypot filled' => [fn ($a) => $a + ['website' => 'http://spam.example']],
            'no form token' => [function ($a) {
                unset($a['form_token']);

                return $a;
            }],
            'forged form token' => [fn ($a) => array_merge($a, ['form_token' => 'not-a-token'])],
            'sent too fast' => [fn ($a) => array_merge($a, ['form_token' => Crypt::encryptString((string) now()->timestamp)])],
            'token too old' => [fn ($a) => array_merge($a, ['form_token' => Crypt::encryptString((string) (now()->timestamp - 8 * 24 * 3600))])],
        ];
    }

    public function test_sending_is_rate_limited_per_address(): void
    {
        $this->push->shouldReceive('sendToLeader')->zeroOrMoreTimes();

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/safeguarding/report', $this->answers(['website' => 'x']))->assertCreated();
        }
        $this->postJson('/safeguarding/report', $this->answers())->assertStatus(429);
        $this->assertSame(0, SafeguardingConcernReport::count());
    }

    public function test_a_blocked_address_is_told_to_phone_the_safeguarding_lead(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/safeguarding/report', ['form_token' => $this->token()])->assertStatus(422);
        }

        $res = $this->postJson('/safeguarding/report', $this->answers())->assertStatus(429);
        $this->assertStringContainsString('phone your Designated Safeguarding Lead', $res->json('message'));
        $this->assertStringNotContainsString(self::SECRET, $res->getContent());
        $this->assertSame('DENY', $res->headers->get('X-Frame-Options'));
        $this->assertSame(0, SafeguardingConcernReport::count());
    }

    public function test_empty_and_bot_requests_from_many_addresses_do_not_use_up_the_daily_limit(): void
    {
        $this->lead();
        $this->push->shouldReceive('sendToLeader')->once()->andReturn([]);

        // 150 junk requests spread over 50 addresses, as in the review.
        for ($i = 0; $i < 50; $i++) {
            $ip = '10.0.'.intdiv($i, 250).'.'.($i % 250 + 1);
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson('/safeguarding/report', [])->assertCreated();
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson('/safeguarding/report', ['form_token' => $this->token()])->assertStatus(422);
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson('/safeguarding/report', $this->answers(['website' => 'x']))->assertCreated();
        }

        $this->assertSame(0, RateLimiter::attempts(SafeguardingConcernWebController::dailyKey()));

        // A new visitor with a real report still gets through.
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.7'])
            ->postJson('/safeguarding/report', $this->answers())->assertCreated();
        $this->assertSame(1, SafeguardingConcernReport::count());
        $this->assertSame(1, RateLimiter::attempts(SafeguardingConcernWebController::dailyKey()));
    }

    public function test_once_the_daily_limit_is_reached_valid_reports_are_refused_with_the_phone_message(): void
    {
        $this->lead();
        $this->push->shouldNotReceive('sendToLeader');

        for ($i = 0; $i < SafeguardingConcernWebController::DAILY_LIMIT; $i++) {
            RateLimiter::hit(SafeguardingConcernWebController::dailyKey(), 24 * 3600);
        }

        $res = $this->postJson('/safeguarding/report', $this->answers())->assertStatus(429);
        $this->assertStringContainsString('phone your Designated Safeguarding Lead', $res->json('message'));
        $this->assertSame(0, SafeguardingConcernReport::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_ticked_lists_cannot_be_longer_than_their_options(): void
    {
        $this->lead();
        $this->push->shouldNotReceive('sendToLeader');

        $res = $this->postJson('/safeguarding/report', $this->answers([
            'concern_types' => array_fill(0, 5000, 'Neglect'),
            'support_needed' => array_fill(0, 5000, 'None identified'),
            'contacted' => array_fill(0, 5000, 'No action taken yet'),
        ]))->assertStatus(422);

        $res->assertJsonValidationErrors(['concern_types', 'support_needed', 'contacted']);
        $this->assertSame(0, SafeguardingConcernReport::count());
        $this->assertSame(0, RateLimiter::attempts(SafeguardingConcernWebController::dailyKey()));
    }

    public function test_the_link_is_a_404_until_the_church_has_an_active_lead(): void
    {
        $this->push->shouldNotReceive('sendToLeader');
        Setting::set(ConcernReportAccess::LEADS_KEY, [], 'json');
        $this->get('/safeguarding/report')->assertNotFound();
        $this->postJson('/safeguarding/report', $this->answers())->assertNotFound();

        $this->leadLeader->update(['is_active' => false]);
        Setting::set(ConcernReportAccess::LEADS_KEY, [$this->leadLeader->id], 'json');
        $this->get('/safeguarding/report')->assertNotFound();
        $this->assertSame(0, SafeguardingConcernReport::count());
    }

    public function test_the_page_uses_the_churchs_emergency_number(): void
    {
        Setting::set(ConcernReportAccess::EMERGENCY_KEY, '999', 'string');
        $this->get('/safeguarding/report')->assertOk()->assertSee('call 999 now.', false);
    }

    public function test_the_link_gives_no_way_to_read_or_list_reports(): void
    {
        $this->get('/safeguarding/report/1')->assertNotFound();
        $this->get('/safeguarding/reports')->assertNotFound();
        $this->getJson('/api/v1/safeguarding/reports')->assertStatus(401);
    }
}
